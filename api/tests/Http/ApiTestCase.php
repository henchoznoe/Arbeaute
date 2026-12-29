<?php

declare(strict_types=1);

namespace Arbeaute\Tests\Http;

use Arbeaute\Config;
use Arbeaute\Http\ApplicationFactory;
use Arbeaute\Http\Services;
use Arbeaute\Tests\Database\DatabaseTestCase;
use Arbeaute\Tests\Support\FixedClock;
use Arbeaute\Tests\Support\RecordingNotifier;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

/**
 * Requêtes HTTP rejouées dans l'application Slim complète — routes,
 * middlewares, sessions — jusqu'à la vraie base MariaDB de test.
 */
abstract class ApiTestCase extends DatabaseTestCase
{
    protected const string SECRET = 'un-secret-de-test-suffisamment-long-32';

    protected const array PASSWORDS = ['arzu' => 'mot-de-passe-d-arzu', 'noe' => 'mot-de-passe-de-noe'];

    /**
     * Ceux du serveur : un test les change pour éprouver les sessions ouvertes.
     *
     * @var array{arzu: string, noe: string}
     */
    protected array $passwords = self::PASSWORDS;

    protected FixedClock $clock;
    protected RecordingNotifier $notifier;

    /** @var array<string, string> */
    protected array $cookies = [];

    /** Vide : envoi désactivé, comme sans SMTP. */
    protected string $mailHost = '';
    protected \Arbeaute\Tests\Support\FakeMailer $mailer;

    /** Dossier jetable qui tient lieu de `public_html/media/uploads`. */
    protected string $mediaRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FixedClock(new DateTimeImmutable('2026-08-09T00:00:00.000Z'));
        $this->notifier = new RecordingNotifier();
        $this->cookies = [];
        $this->mailHost = '';
        $this->mailer = new \Arbeaute\Tests\Support\FakeMailer();
        $this->mediaRoot = sys_get_temp_dir() . '/arbeaute-media-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->mediaRoot)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->mediaRoot, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo) {
                    $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
            }
            rmdir($this->mediaRoot);
        }
        parent::tearDown();
    }

    /**
     * @param 'arzu'|'noe' $account
     * @return array{account: string, password: string}
     */
    protected static function credentials(string $account = 'arzu'): array
    {
        return ['account' => $account, 'password' => self::PASSWORDS[$account]];
    }

    /** Reçoit un code et le recopie, comme une cliente. */
    protected function signInCustomer(string $email = 'lea@example.ch'): void
    {
        $this->cookies = [];
        self::assertSame(200, $this->call('POST', '/api/session/code', ['email' => $email, 'website' => ''])->getStatusCode());
        self::assertSame(200, $this->call('POST', '/api/session', ['email' => $email, 'code' => $this->notifier->loginCode])->getStatusCode());
    }

    /** Envoi d'un fichier comme le fait le navigateur, champ `file` d'un formulaire multipart. */
    protected function upload(string $uri, string $path, string $type): ResponseInterface
    {
        $copy = tempnam(sys_get_temp_dir(), 'upload');
        self::assertIsString($copy);
        copy($path, $copy);
        $file = new UploadedFile((new StreamFactory())->createStreamFromFile($copy), basename($path), $type, (int) filesize($copy), UPLOAD_ERR_OK);

        return $this->call('POST', $uri, files: ['file' => $file]);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, UploadedFile> $files
     */
    protected function call(string $method, string $uri, ?array $body = null, bool $sameOrigin = true, string $ip = '203.0.113.5', array $files = [], string $userAgent = ''): ResponseInterface
    {
        $pdo = $this->pdo;
        $services = new Services(new Config('test', 'http://localhost', 'test', self::SECRET, self::SECRET, $this->passwords['arzu'], $this->passwords['noe'], mailHost: $this->mailHost, mediaRoot: $this->mediaRoot, webRoot: $this->mediaRoot), static fn () => $pdo, $this->clock, $this->notifier, $this->mailer);
        $request = (new ServerRequestFactory())->createServerRequest($method, 'http://www.arbeaute-bulle.test' . $uri, ['REMOTE_ADDR' => $ip])
            ->withHeader('Host', 'www.arbeaute-bulle.test')
            ->withCookieParams($this->cookies);
        if ($userAgent !== '') {
            $request = $request->withHeader('User-Agent', $userAgent);
        }
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = $request->withQueryParams($query);
        if ($sameOrigin) {
            $request = $request->withHeader('Origin', 'https://www.arbeaute-bulle.test');
        }
        if ($files !== []) {
            $request = $request->withHeader('Content-Type', 'multipart/form-data; boundary=test')->withUploadedFiles($files);
        }
        if ($body !== null) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
        }

        $response = ApplicationFactory::create($services)->handle($request);
        foreach ($response->getHeader('Set-Cookie') as $header) {
            if (preg_match('/^([^=]+)=([^;]*)/', $header, $match) === 1) {
                if ($match[2] === '') {
                    unset($this->cookies[$match[1]]);
                } else {
                    $this->cookies[$match[1]] = $match[2];
                }
            }
        }

        return $response;
    }

    /** @return array<string, mixed> */
    protected static function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /** Valeur au chemin `a.b.0.c` d'une réponse décodée, ou `null` si absente. */
    protected static function at(mixed $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }

        return $data;
    }

    protected static function str(mixed $data, string $path): string
    {
        $value = self::at($data, $path);

        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array<mixed> */
    protected static function arrayAt(mixed $data, string $path): array
    {
        $value = self::at($data, $path);

        return is_array($value) ? $value : [];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected static function bookingBody(array $overrides = []): array
    {
        return array_merge([
            'serviceId' => 'svc',
            'startsAt' => '2026-08-10T06:00:00.000Z',
            'firstName' => 'Léa',
            'lastName' => 'Müller',
            'email' => 'lea@example.ch',
            'phone' => '079 123 45 67',
            'comment' => '',
            'consent' => true,
            'website' => '',
        ], $overrides);
    }
}

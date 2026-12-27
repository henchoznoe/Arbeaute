// Contrôle HTTP du preview Apache (`docker compose --profile preview up`).
// Pas de navigateur : seulement les statuts, redirections et en-têtes que
// l'hébergement doit produire. Aucune donnée de production n'est touchée.
const base = process.env.SMOKE_BASE_URL ?? 'http://localhost:8081'

const expectations = [
  ['/', 200],
  ['/404', 200],
  ['/index.html', 301, '/'],
  ['/page-inconnue', 404],
  // Adresses d'un ancien site, encore connues de Google.
  ['/about', 301, '/institut'],
  ['/services', 301, '/prestations'],
  ['/reservation', 200],
  ['/admin', 200],
  // Demandée d'office par les navigateurs et par Google.
  ['/favicon.ico', 200],
  ['/api/health', 200],
  // Répondus par l'API : ni page ni fichier à ces adresses.
  ['/sitemap.xml', 200],
  ['/prestations/soin-inconnu', 404],
  ['/api/inconnue', 404],
  ['/api/vendor/autoload.php', 403],
  ['/api/.env', 403],
  ['/api/composer.json', 403],
  ['/api/public/catalog', 200],
  // Le lien des e-mails garde son adresse historique, servie par l'API.
  [
    '/mes-rendez-vous/connexion?email=inconnue%40example.ch',
    302,
    '/mes-rendez-vous',
  ],
]

// Une ancienne adresse ne redirige qu'une fois la nouvelle page publiée. Sur
// `main`, le build lit le catalogue en ligne : juste avant la migration qui
// change l'adresse, c'est encore l'ancienne page qui doit répondre.
const renamed = [
  [
    '/prestations/epilation-dielectrique-tarif',
    '/prestations/epilation-dielectrique-a-la-minute',
  ],
]
for (const [before, after] of renamed)
  if ((await fetch(base + after)).status === 200)
    expectations.push([before, 301, after])

let failures = 0
for (const [path, status, location] of expectations) {
  const response = await fetch(base + path, { redirect: 'manual' })
  const target = response.headers.get('location')
  const ok =
    response.status === status &&
    (location === undefined ||
      new URL(target ?? '', base).pathname === location)
  if (!ok) failures++
  console.log(
    `${ok ? 'ok  ' : 'FAIL'} ${path} → ${response.status}${target ? ` ${target}` : ''}`,
  )
}

// Les écrans servis par la coquille SPA (administration) ne s'indexent pas ;
// /reservation, prérendue, reste indexable comme dans la version Next.js.
const spa = await fetch(`${base}/admin`)
if (!spa.headers.get('x-robots-tag')?.includes('noindex')) {
  failures++
  console.log('FAIL /admin doit porter X-Robots-Tag: noindex')
}

// Une écriture qui ne vient pas d'une page du site est refusée.
const foreign = await fetch(`${base}/api/bookings`, {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    Origin: 'https://ailleurs.example',
  },
  body: '{}',
})
if (foreign.status !== 403) {
  failures++
  console.log(
    `FAIL POST /api/bookings depuis une autre origine → ${foreign.status}`,
  )
}

// …mais une écriture venue du site lui-même passe, port compris.
const own = await fetch(`${base}/api/customers/lookup`, {
  method: 'POST',
  headers: { 'Content-Type': 'application/json', Origin: base },
  body: JSON.stringify({ email: 'personne@example.ch' }),
})
if (own.status !== 200) {
  failures++
  console.log(`FAIL POST /api/customers/lookup depuis le site → ${own.status}`)
}

if (failures > 0) {
  console.error(`${failures} contrôle(s) en échec`)
  process.exit(1)
}

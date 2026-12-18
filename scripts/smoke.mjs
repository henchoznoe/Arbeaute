// Contrôle HTTP du preview Apache (`docker compose --profile preview up`).
// Pas de navigateur : seulement les statuts, redirections et en-têtes que
// l'hébergement doit produire. Aucune donnée de production n'est touchée.
const base = process.env.SMOKE_BASE_URL ?? 'http://localhost:8081'

const expectations = [
  ['/', 200],
  ['/404', 200],
  ['/index.html', 301, '/'],
  ['/page-inconnue', 404],
  ['/reservation', 200],
  ['/admin', 200],
  ['/api/health', 200],
  ['/api/inconnue', 404],
  ['/api/vendor/autoload.php', 403],
  ['/api/.env', 403],
  ['/api/composer.json', 403],
]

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

const spa = await fetch(`${base}/reservation`)
if (!spa.headers.get('x-robots-tag')?.includes('noindex')) {
  failures++
  console.log('FAIL /reservation doit porter X-Robots-Tag: noindex')
}

if (failures > 0) {
  console.error(`${failures} contrôle(s) en échec`)
  process.exit(1)
}

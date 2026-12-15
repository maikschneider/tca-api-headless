// The generated client of every site: types from the OpenAPI document the CLI
// wrote to var/http/openapi-<site>.json, in var/http/types/<site>.d.ts.
// `bun run check` then type-checks the bodies the HTTP tests kept against them.
import { mkdirSync, readdirSync } from 'node:fs';

const root = `${import.meta.dir}/../..`;
mkdirSync(`${root}/var/http/types`, { recursive: true });

for (const site of readdirSync(`${root}/config/sites`).sort()) {
  const generate = Bun.spawnSync(
    ['tca-api-client', 'generate', `${root}/var/http/openapi-${site}.json`, `${root}/var/http/types/${site}.d.ts`],
    { stdout: 'inherit', stderr: 'inherit' },
  );
  if (generate.exitCode !== 0) {
    process.exit(generate.exitCode);
  }
}

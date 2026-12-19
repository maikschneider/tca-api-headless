import { mkdtemp, readFile, rename, symlink } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { prefix } from '../src/lib/config';

// Deploys two extracted builds the way a static host with release directories
// does (an atomic swap of the docroot symlink), rolls back to the first one and
// checks after every swap that each route of either build answers as in the
// active one (its file, or 404 if it doesn't have the route).
const [previous, next] = process.argv.slice(2).map((build) => resolve(build));
if (!previous || !next) throw new Error('Usage: bun scripts/rollback.ts <previous build> <next build>');

const port = 4410;
const current = join(await mkdtemp(join(tmpdir(), 'website-rollback-')), 'current');

const routes = async (build: string) => (JSON.parse(await readFile(join(build, 'routes.json'), 'utf8')) as { routes: { output: string }[] }).routes.map(({ output }) => output);
const builds = new Map([[previous, new Set(await routes(previous))], [next, new Set(await routes(next))]]);
const outputs = [...new Set([...builds.get(previous)!, ...builds.get(next)!])];
const page = (build: string, output: string) => builds.get(build)!.has(output) ? readFile(join(build, output.slice(prefix.length), 'index.html'), 'utf8') : undefined;

async function activate(build: string) {
  await symlink(build, current + '.next');
  await rename(current + '.next', current);
}

async function verify(build: string, step: string) {
  for (const output of outputs) {
    const expected = await page(build, output);
    const response = await fetch(`http://127.0.0.1:${port}${output}`);
    const answered = expected === undefined ? response.status === 404 : response.status === 200 && await response.text() === expected;
    if (!answered) throw new Error(`${step}: ${output} does not answer as in ${build}`);
  }
  console.log(`${step}: ${outputs.length} routes answer as in ${build}`);
}

const changed: string[] = [];
for (const output of outputs) {
  if (await page(previous, output) !== await page(next, output)) changed.push(output);
}
if (!changed.length) throw new Error('Both builds have identical pages: the drill cannot tell them apart.');
console.log(`Changed between the builds: ${changed.join(', ')}`);

await activate(previous);
const server = Bun.spawn(['bun', 'scripts/serve.ts'], { env: { ...process.env, WEBSITE_DIST: current, PORT: String(port) }, stdout: 'ignore' });
try {
  for (let attempt = 0; !(await fetch(`http://127.0.0.1:${port}${prefix}/`).then(() => true, () => false)); attempt++) {
    if (attempt === 50) throw new Error('The static server did not start.');
    await Bun.sleep(100);
  }
  await verify(previous, 'Deployed');
  await activate(next);
  await verify(next, 'Deployed the next build');
  await activate(previous);
  await verify(previous, 'Rolled back');
} finally {
  server.kill();
}

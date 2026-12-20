import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

// Turns the pull request sample (lighthouserc.json) into a sweep over every
// emitted route of the build, with the same runs and median budgets.
const root = resolve(process.env.WEBSITE_DIST ?? 'dist');
const manifest = JSON.parse(await readFile(`${root}/routes.json`, 'utf8')) as { base: string; routes: { output: string }[] };
const sample = JSON.parse(await readFile('lighthouserc.json', 'utf8'));
const origin = new URL(sample.ci.collect.url[0]).origin;
const base = '/' + manifest.base.split('/').filter(Boolean).map((segment) => segment + '/').join('');
const [shard, shards] = (process.env.LIGHTHOUSE_SHARD ?? '1/1').split('/').map(Number);
if (!(shard >= 1 && shard <= shards)) throw new Error(`LIGHTHOUSE_SHARD must be <n>/<total>, got ${process.env.LIGHTHOUSE_SHARD}`);

// Pages that are meant to stay out of search engines; only the SEO category is
// waived for them. Lighthouse cannot audit a 404 response, so the custom 404
// page is requested as its file.
const noindex = ['404.html'];
const robots = async (file: string) => (await readFile(`${root}/${file}`, 'utf8')).match(/<meta name="robots" content="([^"]*)"/)?.[1] ?? '';

const failures: string[] = [];
for (const file of noindex) {
  if (!(await robots(file)).includes('noindex')) failures.push(`${file} is listed as noindex but is indexable`);
}
for (const { output } of manifest.routes) {
  if ((await robots(`${output.slice(base.length)}index.html`)).includes('noindex')) failures.push(`${output} is noindex but not listed as an exception`);
}
if (failures.length) {
  console.error(failures.join('\n'));
  process.exit(1);
}

const excepted = noindex.map((file) => origin + base + file);
const urls = [...manifest.routes.map(({ output }) => origin + output), ...excepted].filter((_, index) => index % shards === shard - 1);
const alternatives = excepted.map((url) => url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
const { 'categories:seo': _seo, ...withoutSeo } = sample.ci.assert.assertions;
const outputDir = `../var/website/lighthouse-sweep/${shard}`;

const config = {
  ci: {
    collect: { ...sample.ci.collect, url: urls },
    assert: {
      assertMatrix: [
        { matchingUrlPattern: `^(?!(${alternatives})$)`, assertions: sample.ci.assert.assertions },
        { matchingUrlPattern: `^(${alternatives})$`, assertions: withoutSeo },
      ],
    },
    upload: { ...sample.ci.upload, outputDir },
  },
};
await mkdir(outputDir, { recursive: true });
await writeFile(`${outputDir}/lighthouserc.json`, JSON.stringify(config, null, '\t') + '\n');
console.log(`Shard ${shard}/${shards}: ${urls.length} of ${manifest.routes.length + excepted.length} URLs`);

// The arguments are the Lighthouse CI command, run with the generated config.
const lighthouse = Bun.spawn([...process.argv.slice(2), `--config=${outputDir}/lighthouserc.json`], { stdio: ['inherit', 'inherit', 'inherit'] });
process.exit(await lighthouse.exited);

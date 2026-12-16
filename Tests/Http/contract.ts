// The contract of every site of the DDEV instance: the OpenAPI document the CLI
// writes for it (`tca-api:openapi <site> --output var/http/openapi-<site>.json`),
// a validator for the bodies it documents, and the bodies validated so far,
// written as TypeScript to type-check them (`bun run check`) against the client
// generated from the same document (`bun run types`).
import { readdirSync, mkdirSync, writeFileSync } from 'node:fs';
import { expect } from 'bun:test';
import Ajv2020, { type ValidateFunction } from 'ajv/dist/2020.js';
import addFormats from 'ajv-formats';

export type Json = Record<string, any>;

export const base = (process.env.TYPO3_BASE_URL ?? 'http://tca-api-headless.ddev.site').replace(/\/$/, '');
const root = `${import.meta.dir}/../..`;

export interface Site {
  identifier: string;
  rootPageId: number;
  spec: Json;
  ajv: Ajv2020;
  /** Paths of the language bases below the TYPO3 base, e.g. "/catalog/" or "/de/". */
  bases: string[];
}

export const sites: Site[] = await Promise.all(
  readdirSync(`${root}/config/sites`).sort().map(async (identifier): Promise<Site> => {
    const config = Bun.YAML.parse(await Bun.file(`${root}/config/sites/${identifier}/config.yaml`).text()) as Json;
    const sitePath = new URL(config.base).pathname;
    const spec = await Bun.file(`${root}/var/http/openapi-${identifier}.json`).json();
    const ajv = new Ajv2020({ strict: false, allErrors: true });
    addFormats(ajv);
    ajv.addSchema(spec, 'openapi');

    return {
      identifier,
      rootPageId: config.rootPageId,
      spec,
      ajv,
      bases: config.languages
        .filter((language: Json) => language.enabled !== false)
        .map((language: Json) => sitePath + String(language.base).replace(/^\//, '')),
    };
  }),
);

export function site(identifier: string): Site {
  const found = sites.find((candidate) => candidate.identifier === identifier);
  if (found === undefined) {
    throw new Error(`No site ${identifier} in config/sites`);
  }

  return found;
}

/** The site of a URL by its longest language base, and the API path below that base. */
export function locate(url: string): { site: Site; apiPath: string } {
  const { pathname } = new URL(url);
  let match: { site: Site; apiPath: string; length: number } | undefined;
  for (const candidate of sites) {
    for (const languageBase of candidate.bases) {
      if (pathname.startsWith(languageBase) && languageBase.length > (match?.length ?? 0)) {
        match = { site: candidate, apiPath: '/' + pathname.slice(languageBase.length), length: languageBase.length };
      }
    }
  }
  if (match === undefined) {
    throw new Error(`No site serves ${url}`);
  }

  return match;
}

/** The path template of the spec that matches an API path, e.g. "/_api/headless_pages/{uid}". */
export function template({ spec }: Site, apiPath: string): string {
  const found = Object.keys(spec.paths).find((candidate) =>
    new RegExp(`^${candidate.replace(/\{[^}]+\}/g, '[^/]+')}$`).test(apiPath),
  );
  if (found === undefined) {
    throw new Error(`The spec has no path for ${apiPath}`);
  }

  return found;
}

const pointer = (...segments: (string | number)[]): string =>
  segments.map((segment) => encodeURIComponent(String(segment).replaceAll('~', '~0').replaceAll('/', '~1'))).join('/');

/** The validator of the body the spec documents for an operation, status and media type. */
export function validator(site: Site, path: string, method: string, status: number, mediaType: string): ValidateFunction {
  const content = site.spec.paths[path]?.[method]?.responses?.[status]?.content;
  if (content?.[mediaType]?.schema === undefined) {
    throw new Error(`The spec of ${site.identifier} documents no ${mediaType} body for ${status} of ${method.toUpperCase()} ${path}`);
  }
  const ref = `openapi#/${pointer('paths', path, method, 'responses', status, 'content', mediaType, 'schema')}`;

  return site.ajv.getSchema(ref) ?? site.ajv.compile({ $ref: ref });
}

interface Recorded {
  path: string;
  method: string;
  status: number;
  mediaType: string;
  body: string;
}

const recorded = new Map<string, Map<string, Recorded>>();

// Asserts that a body of a URL matches the spec of its site, and keeps it for
// the type check of the generated client.
export function assertContract(url: string, method: string, status: number, mediaType: string, body: unknown): void {
  const { site, apiPath } = locate(url);
  const path = template(site, apiPath);
  const validate = validator(site, path, method, status, mediaType);
  expect(validate(body), `${method.toUpperCase()} ${url}: ${site.ajv.errorsText(validate.errors)}`).toBe(true);

  const json = JSON.stringify(body);
  const bodies = recorded.get(site.identifier) ?? new Map<string, Recorded>();
  bodies.set(`${path} ${method} ${status} ${mediaType} ${json}`, { path, method, status, mediaType, body: json });
  recorded.set(site.identifier, bodies);
}

// Writes the bodies a test file kept to var/http/records/<suite>/<site>.ts: each
// body has to satisfy the type of its response in var/http/types/<site>.d.ts.
export function writeRecords(suite: string): void {
  const directory = `${root}/var/http/records/${suite}`;
  mkdirSync(directory, { recursive: true });
  for (const { identifier } of sites) {
    const lines = [
      `// Bodies of the site "${identifier}" from Tests/Http/${suite}.test.ts, checked against its generated client.`,
      `import type { paths } from '../../types/${identifier}';`,
      '',
      ...[...(recorded.get(identifier)?.values() ?? [])].map(({ path, method, status, mediaType, body }) =>
        `(${body}) satisfies paths[${JSON.stringify(path)}][${JSON.stringify(method)}]['responses'][${status}]['content'][${JSON.stringify(mediaType)}];`,
      ),
      '',
    ];
    writeFileSync(`${directory}/${identifier}.ts`, lines.join('\n'));
  }
  recorded.clear();
}

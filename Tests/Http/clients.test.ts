// The generated clients name only real values of a discriminator: openapi-typescript
// adds the property to each member of a discriminated union, with the value the
// mapping gives the member, else the member's schema name, which no body carries.
// Checks the client of every site (`bun run types`) against its document, and the
// committed ones of the demo and the website. The website's documents exist in the
// Website workflow only (var/website, `bun test clients.test.ts -t website`);
// elsewhere its clients are checked for schema names only.
import { describe, expect, test } from 'bun:test';
import { existsSync, readdirSync } from 'node:fs';

type Json = Record<string, any>;

const root = `${import.meta.dir}/../..`;

interface Literal {
  schema: string;
  property: string;
  value: string;
}

/** The schema names of a generated file and the discriminator values openapi-typescript added. */
function parse(source: string): { schemas: Set<string>; literals: Literal[] } {
  const lines = source.split('\n');
  const start = lines.indexOf('    schemas: {');
  expect(start, 'components.schemas').toBeGreaterThan(-1);
  const schemas = new Set<string>();
  const literals: Literal[] = [];
  let schema = '';
  for (let index = start + 1; index < lines.length && lines[index] !== '    };'; index++) {
    const name = lines[index].match(/^ {8}"?([^\s"?:]+)"?\??: /);
    if (name !== null) {
      schema = name[1];
      schemas.add(schema);
    }
    if (lines[index].includes('discriminator enum property added by openapi-typescript')) {
      const property = lines.slice(index + 1).find((line) => !/^\s*\*/.test(line))?.match(/^\s*"?([^"?:]+)"?: "(.*)";$/);
      expect(property, `${schema}: ${lines[index + 3]}`).not.toBeNull();
      literals.push({ schema, property: property![1], value: property![2] });
    }
  }

  return { schemas, literals };
}

function values(spec: Json, { schema, property }: Literal): unknown[] {
  const definition = spec.components.schemas[schema]?.properties?.[property] ?? {};

  return definition.const !== undefined ? [definition.const] : (definition.enum ?? []);
}

const types = `${root}/var/http/types`;
const websiteDocument = (file: string) => `var/website/${file.replace(/\.d\.ts$/, '.json')}`;

// Each client with the document it was generated from.
const clients: [string, string | undefined][] = [
  ...(existsSync(types) ? readdirSync(types) : []).map((file): [string, string] => [`var/http/types/${file}`, `var/http/openapi-${file.replace(/\.d\.ts$/, '.json')}`]),
  ['demo/src/api/schema.d.ts', 'var/http/openapi-main.json'],
  ['demo/src/api/catalog.d.ts', 'var/http/openapi-catalog.json'],
  ...readdirSync(`${root}/website/src/api`)
    .filter((file) => file.endsWith('.d.ts'))
    .map((file): [string, string | undefined] => [`website/src/api/${file}`, existsSync(`${root}/${websiteDocument(file)}`) ? websiteDocument(file) : undefined]),
];

describe('generated clients', () => {
  test.each(clients)('%s narrows on real discriminator values only', async (file, document) => {
    const { schemas, literals } = parse(await Bun.file(`${root}/${file}`).text());
    const spec: Json | undefined = document === undefined ? undefined : await Bun.file(`${root}/${document}`).json();

    for (const literal of literals) {
      expect(schemas.has(literal.value), `${literal.schema}.${literal.property} = "${literal.value}" is a schema name`).toBe(false);
      if (spec !== undefined) {
        expect(values(spec, literal), `${literal.schema}.${literal.property}`).toContain(literal.value);
      }
    }
  });

  test('the content types of a discriminated catalog are narrowed', async () => {
    const { literals } = parse(await Bun.file(`${types}/grid.d.ts`).text());

    expect(literals.map(({ value }) => value).sort()).toEqual(['grid_columns', 'grid_section', 'shortcut', 'text']);
  });
});

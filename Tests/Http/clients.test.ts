// The generated clients name only real values of a discriminator: openapi-typescript
// adds the property to each member of a discriminated union, with the value the
// mapping gives the member, else the member's schema name, which no body carries.
// Checks the clients of every site (`bun run types`) and the committed ones of
// the demo and the website.
import { describe, expect, test } from 'bun:test';
import { readdirSync } from 'node:fs';
import { type Json, site, sites } from './contract';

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
  expect(start, 'components.schemas').toBeGreaterThan(-1);

  return { schemas, literals };
}

function values(spec: Json, { schema, property }: Literal): unknown[] {
  const definition = spec.components.schemas[schema]?.properties?.[property] ?? {};

  return definition.const !== undefined ? [definition.const] : (definition.enum ?? []);
}

describe('generated clients', () => {
  const clients: [string, Json | undefined][] = [
    ...sites.map(({ identifier, spec }): [string, Json] => [`var/http/types/${identifier}.d.ts`, spec]),
    ['demo/src/api/schema.d.ts', site('main').spec],
    ['demo/src/api/catalog.d.ts', site('catalog').spec],
    ...readdirSync(`${root}/website/src/api`).filter((file) => file.endsWith('.d.ts')).map((file): [string, undefined] => [`website/src/api/${file}`, undefined]),
  ];

  test.each(clients)('%s narrows on real discriminator values only', async (file, spec) => {
    const { schemas, literals } = parse(await Bun.file(`${root}/${file}`).text());

    for (const literal of literals) {
      expect(schemas.has(literal.value), `${literal.schema}.${literal.property} = "${literal.value}" is a schema name`).toBe(false);
      if (spec !== undefined) {
        expect(values(spec, literal), `${literal.schema}.${literal.property}`).toContain(literal.value);
      }
    }
  });

  test('the content types of a discriminated catalog are narrowed', async () => {
    const { literals } = parse(await Bun.file(`${root}/var/http/types/grid.d.ts`).text());

    expect(literals.map(({ value }) => value).sort()).toEqual(['grid_columns', 'grid_section', 'shortcut', 'text']);
  });
});

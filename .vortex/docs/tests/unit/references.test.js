import fs from 'fs';
import path from 'path';

const DEVELOPMENT_DIR = path.resolve(__dirname, '../../content/development');

const read = file => fs.readFileSync(path.join(DEVELOPMENT_DIR, file), 'utf8');

// Babel's loose mode spreads an iterator as 1 item, so use 'Array.from()'.
const collect = (content, pattern) =>
  Array.from(content.matchAll(pattern), match => match[1]);

const unique = items =>
  items.filter((item, index) => items.indexOf(item) === index);

const commands = read('commands.mdx');
const variables = read('variables.mdx');
const names = collect(commands, /^### `vortex ([^`]+)`$/gm);
const anchors = collect(variables, /<Anchor id="([^"]+)" \/>/g);
const variableRows = variables
  .slice(
    variables.indexOf('## Variables list'),
    variables.indexOf('### Settings of origins and depots')
  )
  .split('\n')
  .filter(line => line.startsWith('| ') && !/^\| (Name|---) /.test(line));

describe('Command reference', () => {
  test('lists commands in order and once', () => {
    expect(names.length).toBeGreaterThan(0);
    expect(names).toEqual(unique(names).sort());
  });

  test('links only to variables that the variable reference has', () => {
    const links = collect(commands, /\(variables\.mdx#([^)]+)\)/g);

    expect(links.length).toBeGreaterThan(0);
    expect(links.filter(link => !anchors.includes(link))).toEqual([]);
  });
});

describe('Variable reference', () => {
  test('gives every variable its own anchor', () => {
    expect(variableRows.length).toBeGreaterThan(0);
    expect(
      variableRows.filter(row => !/^\| <Anchor id="[^"]+" \/>`/.test(row))
    ).toEqual([]);
    expect(anchors).toHaveLength(variableRows.length);
    expect(anchors).toEqual(unique(anchors));
  });

  test('gives every variable 4 cells on 1 table row', () => {
    const cells = row => row.split(/(?<!\\)\|/).length - 2;

    expect(variableRows.filter(row => cells(row) !== 4)).toEqual([]);
  });

  test('names only commands that the command reference has', () => {
    const users = variableRows.flatMap(row =>
      collect(row.split(' | ').pop(), /`vortex ([^`]+)`/g)
    );

    expect(users.length).toBeGreaterThan(0);
    expect(users.filter(user => !names.includes(user))).toEqual([]);
  });
});

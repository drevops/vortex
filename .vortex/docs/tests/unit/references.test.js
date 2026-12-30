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
    expect(anchors.length).toBeGreaterThan(0);
    expect(anchors).toEqual(unique(anchors));
  });

  test('keeps every variable on 1 table row', () => {
    const rows = variables
      .split('\n')
      .filter(line => line.startsWith('| <Anchor'));

    expect(rows).toHaveLength(anchors.length);
    expect(rows.filter(row => !row.endsWith(' |'))).toEqual([]);
  });

  test('names only commands that the command reference has', () => {
    const list = variables.slice(variables.indexOf('## Variables list'));
    const rows = list.split('\n').filter(line => line.startsWith('| <Anchor'));
    const users = rows.flatMap(row =>
      collect(row.split(' | ').pop(), /`vortex ([^`]+)`/g)
    );

    expect(users.length).toBeGreaterThan(0);
    expect(users.filter(user => !names.includes(user))).toEqual([]);
  });
});

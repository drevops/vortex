// 'versions.js' reads the environment when it loads, so each case loads a
// fresh copy of the module after setting the variables.
const loadVersions = env => {
  const original = { ...process.env };
  delete process.env.VORTEX_DOCS_COMBINED;
  delete process.env.VORTEX_CURRENT_MAJOR;
  Object.assign(process.env, env);

  let versions;
  jest.isolateModules(() => {
    versions = require('../../versions.js');
  });

  process.env = original;

  return versions;
};

describe('versions.js', () => {
  test.each([
    [
      'single version',
      {},
      {
        docsVersions: {},
        versionNavbarItems: [],
        versionRedirects: [],
        llmsVersions: {},
      },
    ],
    [
      'combined with major 1 current',
      { VORTEX_DOCS_COMBINED: '1' },
      {
        docsVersions: {
          lastVersion: '1.x',
          versions: {
            '1.x': { label: 'v1', badge: false },
            current: { label: 'v2', path: 'v2', banner: 'unreleased' },
          },
        },
        versionNavbarItems: [
          { type: 'docsVersionDropdown', position: 'right' },
        ],
        versionRedirects: [{ from: '/docs/v1', to: '/docs' }],
        llmsVersions: { versions: 'auto' },
      },
    ],
    [
      'combined with major 2 current',
      { VORTEX_DOCS_COMBINED: '1', VORTEX_CURRENT_MAJOR: '2' },
      {
        docsVersions: {
          lastVersion: '2.x',
          versions: {
            '2.x': { label: 'v2', badge: false },
            current: { label: 'v1', path: 'v1', banner: 'unmaintained' },
          },
        },
        versionNavbarItems: [
          { type: 'docsVersionDropdown', position: 'right' },
        ],
        versionRedirects: [{ from: '/docs/v2', to: '/docs' }],
        llmsVersions: { versions: 'auto' },
      },
    ],
    [
      'combined flag set to another value',
      { VORTEX_DOCS_COMBINED: 'true' },
      {
        docsVersions: {},
        versionNavbarItems: [],
        versionRedirects: [],
        llmsVersions: {},
      },
    ],
  ])('%s', (_name, env, expected) => {
    const versions = loadVersions(env);

    expect(versions.docsVersions).toEqual(expected.docsVersions);
    expect(versions.versionNavbarItems).toEqual(expected.versionNavbarItems);
    expect(versions.versionRedirects).toEqual(expected.versionRedirects);
    expect(versions.llmsVersions).toEqual(expected.llmsVersions);
  });
});

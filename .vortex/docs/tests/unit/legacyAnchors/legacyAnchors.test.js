import fs from 'fs';
import path from 'path';

import {
  LEGACY_ANCHORS,
  onRouteDidUpdate,
  redirectLegacyAnchor,
  resolveLegacyAnchor,
} from '../../../src/clientModules/legacyAnchors';

const CONTENT_DIR = path.resolve(__dirname, '../../../content');

// Shipped template files link to these anchors, so each keeps a short stub
// section on the old page for readers without JavaScript.
const STUB_ANCHORS = [
  '/docs/continuous-integration#test-parallelism',
  '/docs/development/provision#run-custom-scripts',
  '/docs/installation#verify-the-installer',
];

// Returns the content file that serves a '/docs' URL path, or null.
const urlToFile = url => {
  const relative = url.replace(/^\/docs\/?/, '');
  const candidates = [
    path.join(CONTENT_DIR, `${relative}.mdx`),
    path.join(CONTENT_DIR, relative, 'README.mdx'),
  ];

  return candidates.find(candidate => fs.existsSync(candidate)) || null;
};

// Converts heading text to the anchor Docusaurus generates for it.
const slugify = heading =>
  heading
    .toLowerCase()
    .replace(/[`'".,:()/?]/g, '')
    .trim()
    .replace(/\s+/g, '-');

const headingAnchors = file =>
  fs
    .readFileSync(file, 'utf8')
    .split('\n')
    .filter(line => /^#{2,6} /.test(line))
    .map(line => slugify(line.replace(/^#+ /, '')));

describe('resolveLegacyAnchor', () => {
  test.each(Object.entries(LEGACY_ANCHORS))(
    'resolves %s',
    (legacy, expected) => {
      const [pathname, anchor] = legacy.split('#');

      expect(resolveLegacyAnchor(pathname, `#${anchor}`)).toBe(expected);
    }
  );

  test.each([
    ['/docs/development/provision/', '#generated-content'],
    ['/docs/development/provision//', '#generated-content'],
  ])('ignores trailing slashes in %s', (pathname, hash) => {
    expect(resolveLegacyAnchor(pathname, hash)).toBe(
      '/docs/development/provision/custom-scripts#generated-content'
    );
  });

  test.each([
    ['/docs/development/provision', ''],
    ['/docs/development/provision', '#database-sanitization'],
    ['/docs/development/provision/custom-scripts', '#generated-content'],
    ['/docs/v2/development/provision', '#generated-content'],
    ['/', '#generated-content'],
  ])('returns null for %s%s', (pathname, hash) => {
    expect(resolveLegacyAnchor(pathname, hash)).toBeNull();
  });
});

describe('redirectLegacyAnchor', () => {
  test('navigates to the new URL of a moved section', () => {
    const navigate = jest.fn();

    const target = redirectLegacyAnchor(
      { pathname: '/docs/installation', hash: '#verify-with-gpg' },
      navigate
    );

    expect(target).toBe('/docs/installation/verify-installer#verify-with-gpg');
    expect(navigate).toHaveBeenCalledWith(target);
  });

  test('stays on the page when the anchor did not move', () => {
    const navigate = jest.fn();

    const target = redirectLegacyAnchor(
      { pathname: '/docs/installation', hash: '#before-you-begin' },
      navigate
    );

    expect(target).toBeNull();
    expect(navigate).not.toHaveBeenCalled();
  });
});

describe('onRouteDidUpdate', () => {
  // jsdom can't replace 'window.location', so 'redirectLegacyAnchor' covers
  // the navigation with an injected function.
  test('leaves the location alone when the anchor did not move', () => {
    const before = window.location.href;

    onRouteDidUpdate({
      location: { pathname: '/docs/continuous-integration', hash: '#jobs' },
    });

    expect(window.location.href).toBe(before);
  });
});

describe('LEGACY_ANCHORS targets', () => {
  test.each(Object.values(LEGACY_ANCHORS))('%s exists', target => {
    const [url, anchor] = target.split('#');
    const file = urlToFile(url);

    expect(file).not.toBeNull();

    if (anchor) {
      expect(headingAnchors(file)).toContain(anchor);
    }
  });

  test.each(Object.keys(LEGACY_ANCHORS))(
    '%s is a stub or gone from the old page',
    legacy => {
      const [url, anchor] = legacy.split('#');
      const file = urlToFile(url);

      expect(file).not.toBeNull();
      expect(headingAnchors(file).includes(anchor)).toBe(
        STUB_ANCHORS.includes(legacy)
      );
    }
  );
});

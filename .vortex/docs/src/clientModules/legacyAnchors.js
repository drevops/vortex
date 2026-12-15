/**
 * Sends a link to a section that moved to its own page to the new URL.
 *
 * Keys are the old '/docs' path and anchor; values are the new URL. A section
 * that became a whole page maps to the page without an anchor.
 */
export const LEGACY_ANCHORS = {
  '/docs/development/visual-regression#account-setup':
    '/docs/development/visual-regression/setup#account-setup',
  '/docs/development/visual-regression#repository-configuration':
    '/docs/development/visual-regression/setup#repository-configuration',
  '/docs/development/visual-regression#secrets':
    '/docs/development/visual-regression/setup#secrets',
  '/docs/development/visual-regression#variables':
    '/docs/development/visual-regression/setup#variables',
  '/docs/development/visual-regression#deployment-side-configuration':
    '/docs/development/visual-regression/setup#deployment-side-configuration',
  '/docs/development/visual-regression#limit-which-branches-dispatch':
    '/docs/development/visual-regression/behavior#limit-which-branches-dispatch',
  '/docs/development/visual-regression#automated-dependency-prs':
    '/docs/development/visual-regression/behavior#automated-dependency-prs',
  '/docs/development/visual-regression#default-behavior-out-of-the-box':
    '/docs/development/visual-regression/behavior#default-behavior-out-of-the-box',
  '/docs/development/visual-regression#release-and-other-non-pr-deployments':
    '/docs/development/visual-regression/behavior#release-and-other-non-pr-deployments',
  '/docs/development/visual-regression#how-the-pr-is-resolved':
    '/docs/development/visual-regression/behavior#how-the-pr-is-resolved',
  '/docs/development/visual-regression#missed-window-behavior':
    '/docs/development/visual-regression/behavior#missed-window-behavior',
  '/docs/development/visual-regression#jobs':
    '/docs/development/visual-regression/behavior#jobs',
  '/docs/development/visual-regression#costs-and-quotas':
    '/docs/development/visual-regression/behavior#costs-and-quotas',
  '/docs/development/dependency-updates#continuous-integration':
    '/docs/development/dependency-updates/continuous-integration',
  '/docs/development/dependency-updates#set-up-the-self-hosted-service':
    '/docs/development/dependency-updates/continuous-integration#set-up-the-self-hosted-service',
  '/docs/development/dependency-updates#dependency-dashboard':
    '/docs/development/dependency-updates/continuous-integration#dependency-dashboard',
  '/docs/development/dependency-updates#configuration':
    '/docs/development/dependency-updates/configuration',
  '/docs/development/dependency-updates#composer-version':
    '/docs/development/dependency-updates/configuration#composer-version',
  '/docs/development/dependency-updates#pr-throughput-and-presentation':
    '/docs/development/dependency-updates/configuration#pr-throughput-and-presentation',
  '/docs/development/dependency-updates#disabled-updates':
    '/docs/development/dependency-updates/configuration#disabled-updates',
  '/docs/installation#install-vortex-into-an-existing-project':
    '/docs/installation/existing-project',
  '/docs/installation#1-choose-the-names-1':
    '/docs/installation/existing-project#1-choose-the-names',
  '/docs/installation#2-copy-your-project-aside':
    '/docs/installation/existing-project#2-copy-your-project-aside',
  '/docs/installation#3-clean-the-working-copy':
    '/docs/installation/existing-project#3-clean-the-working-copy',
  '/docs/installation#4-install-vortex':
    '/docs/installation/existing-project#4-install-vortex',
  '/docs/installation#5-commit-the-installed-structure':
    '/docs/installation/existing-project#5-commit-the-installed-structure',
  '/docs/installation#6-merge-your-project-back':
    '/docs/installation/existing-project#6-merge-your-project-back',
  '/docs/installation#7-commit-and-push':
    '/docs/installation/existing-project#7-commit-and-push',
  '/docs/installation#8-set-up-deployments-and-continuous-integration':
    '/docs/installation/existing-project#8-set-up-deployments-and-continuous-integration',
  '/docs/installation#verify-the-installer':
    '/docs/installation/verify-installer',
  '/docs/installation#verify-with-the-github-cli':
    '/docs/installation/verify-installer#verify-with-the-github-cli',
  '/docs/installation#verify-with-gpg':
    '/docs/installation/verify-installer#verify-with-gpg',
  '/docs/development/composer#patch-dependencies':
    '/docs/development/composer/patches',
  '/docs/development/composer#the-patcheslockjson-file':
    '/docs/development/composer/patches#the-patcheslockjson-file',
  '/docs/development/composer#add-a-patch':
    '/docs/development/composer/patches#add-a-patch',
  '/docs/development/composer#remove-a-patch':
    '/docs/development/composer/patches#remove-a-patch',
  '/docs/development/composer#composerjson-reference':
    '/docs/development/composer/reference',
  '/docs/development/composer#file-overview':
    '/docs/development/composer/reference#file-overview',
  '/docs/development/composer#name':
    '/docs/development/composer/reference#name',
  '/docs/development/composer#description':
    '/docs/development/composer/reference#description',
  '/docs/development/composer#type':
    '/docs/development/composer/reference#type',
  '/docs/development/composer#license':
    '/docs/development/composer/reference#license',
  '/docs/development/composer#repositories':
    '/docs/development/composer/reference#repositories',
  '/docs/development/composer#require':
    '/docs/development/composer/reference#require',
  '/docs/development/composer#require-dev':
    '/docs/development/composer/reference#require-dev',
  '/docs/development/composer#conflict':
    '/docs/development/composer/reference#conflict',
  '/docs/development/composer#minimum-stability':
    '/docs/development/composer/reference#minimum-stability',
  '/docs/development/composer#prefer-stable':
    '/docs/development/composer/reference#prefer-stable',
  '/docs/development/composer#config':
    '/docs/development/composer/reference#config',
  '/docs/development/composer#autoload-dev':
    '/docs/development/composer/reference#autoload-dev',
  '/docs/development/composer#extra':
    '/docs/development/composer/reference#extra',
  '/docs/development/provision#database':
    '/docs/development/provision/database#database',
  '/docs/development/provision#fetch-the-database':
    '/docs/development/provision/database#fetch-the-database',
  '/docs/development/provision#refresh-the-database':
    '/docs/development/provision/database#refresh-the-database',
  '/docs/development/provision#import-and-run-updates-ahoy-provision':
    '/docs/development/provision/database#import-and-run-updates-ahoy-provision',
  '/docs/development/provision#import-only-ahoy-import-db':
    '/docs/development/provision/database#import-only-ahoy-import-db',
  '/docs/development/provision#export-the-database':
    '/docs/development/provision/database#export-the-database',
  '/docs/development/provision#files':
    '/docs/development/provision/database#files',
  '/docs/development/provision#fetch-the-files':
    '/docs/development/provision/database#fetch-the-files',
  '/docs/development/provision#run-custom-scripts':
    '/docs/development/provision/custom-scripts',
  '/docs/development/provision#conditional-execution':
    '/docs/development/provision/custom-scripts#conditional-execution',
  '/docs/development/provision#demo-modules':
    '/docs/development/provision/custom-scripts#demo-modules',
  '/docs/development/provision#development-modules':
    '/docs/development/provision/custom-scripts#development-modules',
  '/docs/development/provision#generated-content':
    '/docs/development/provision/custom-scripts#generated-content',
  '/docs/development/provision#migration':
    '/docs/development/provision/custom-scripts#migration',
  '/docs/development/provision#search-indexing':
    '/docs/development/provision/custom-scripts#search-indexing',
  '/docs/development/provision#deploy-hooks':
    '/docs/development/provision/deploy-hooks',
  '/docs/development/provision#hook-types-overview':
    '/docs/development/provision/deploy-hooks#hook-types-overview',
  '/docs/development/provision#example-deploy-hook':
    '/docs/development/provision/deploy-hooks#example-deploy-hook',
  '/docs/development/provision#debug-deploy-hooks':
    '/docs/development/provision/deploy-hooks#debug-deploy-hooks',
  '/docs/continuous-integration#security-audit':
    '/docs/continuous-integration/security-audit',
  '/docs/continuous-integration#code-scanning':
    '/docs/continuous-integration/security-audit#code-scanning',
  '/docs/continuous-integration#caching-strategy':
    '/docs/continuous-integration/caching#caching-strategy',
  '/docs/continuous-integration#reset-the-cache':
    '/docs/continuous-integration/caching#reset-the-cache',
  '/docs/continuous-integration#dump-file-source-for-a-database-image':
    '/docs/continuous-integration/caching#dump-file-source-for-a-database-image',
  '/docs/continuous-integration#working-tree-check':
    '/docs/continuous-integration/caching#working-tree-check',
  '/docs/continuous-integration#test-parallelism':
    '/docs/continuous-integration/test-parallelism',
  '/docs/continuous-integration#what-runs-where':
    '/docs/continuous-integration/test-parallelism#what-runs-where',
  '/docs/continuous-integration#choose-which-container-runs-what':
    '/docs/continuous-integration/test-parallelism#choose-which-container-runs-what',
  '/docs/continuous-integration#give-a-tool-its-own-container':
    '/docs/continuous-integration/test-parallelism#give-a-tool-its-own-container',
  '/docs/continuous-integration#balance-behat-tests':
    '/docs/continuous-integration/test-parallelism#balance-behat-tests',
  '/docs/continuous-integration#add-more-containers':
    '/docs/continuous-integration/test-parallelism#add-more-containers',
  '/docs/continuous-integration#maintenance':
    '/docs/continuous-integration/maintenance',
  '/docs/continuous-integration#pin-ssh-host-keys':
    '/docs/continuous-integration/maintenance#pin-ssh-host-keys',
  '/docs/continuous-integration#enable-debug-mode':
    '/docs/continuous-integration/maintenance#enable-debug-mode',
  '/docs/continuous-integration#runner-disk-space':
    '/docs/continuous-integration/maintenance#runner-disk-space',
  '/docs/continuous-integration#update-ci-runner-image':
    '/docs/continuous-integration/maintenance#update-ci-tool-versions',
  '/docs/continuous-integration/maintenance#update-ci-runner-image':
    '/docs/continuous-integration/maintenance#update-ci-tool-versions',
  '/docs/continuous-integration#ignore-tool-failures':
    '/docs/continuous-integration/maintenance#ignore-tool-failures',
  '/docs/continuous-integration#configure-deployment-skip-conditions':
    '/docs/continuous-integration/maintenance#configure-deployment-skip-conditions',
  '/docs/development/database-storage#refresh-the-store-on-demand':
    '/docs/development/database-storage/store#refresh-the-store-on-demand',
  '/docs/development/database-storage#fetch-from-the-source-directly':
    '/docs/development/database-storage/store#fetch-from-the-source-directly',
  '/docs/development/database-storage#multiple-databases':
    '/docs/development/database-storage/store#multiple-databases',
  '/docs/development/database-storage#push-to-several-destinations':
    '/docs/development/database-storage/store#push-to-several-destinations',
  '/docs/development/database-storage#tell-pushes-apart':
    '/docs/development/database-storage/store',
  '/docs/development/database-storage#use-a-file-suffix':
    '/docs/development/database-storage/store',
  '/docs/development/database-storage#set-up-an-ftp-store':
    '/docs/development/database-storage/ftp-store',
  '/docs/development/database-storage#set-up-an-s3-store':
    '/docs/development/database-storage/s3-store',
};

/**
 * Returns the new URL for a moved section, or null when the anchor didn't move.
 */
export function resolveLegacyAnchor(pathname, hash) {
  if (!hash) {
    return null;
  }

  const path = pathname.length > 1 ? pathname.replace(/\/+$/, '') : pathname;

  return LEGACY_ANCHORS[`${path}${hash}`] || null;
}

/**
 * Navigates to the new URL of a moved section and returns it.
 */
export function redirectLegacyAnchor(location, navigate) {
  const target = resolveLegacyAnchor(location.pathname, location.hash);

  if (target) {
    navigate(target);
  }

  return target;
}

export function onRouteDidUpdate({ location }) {
  redirectLegacyAnchor(location, url => window.location.replace(url));
}

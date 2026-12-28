<?php

declare(strict_types=1);

namespace DrevOps\VortexTooling\Command;

use DrevOps\VortexTooling\Contract;
use DrevOps\VortexTooling\Dataset;
use DrevOps\VortexTooling\Decision\Decision;
use DrevOps\VortexTooling\Decision\Facts;
use DrevOps\VortexTooling\Decision\Location;
use DrevOps\VortexTooling\Decision\Operation;
use DrevOps\VortexTooling\Decision\Reason;
use DrevOps\VortexTooling\Files\FilesLayout;
use DrevOps\VortexTooling\Files\FileTree;
use DrevOps\VortexTooling\SignalGuard;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Replaces the sensitive files of the site with dummies.
 */
#[AsCommand('sanitize files', 'Replace the sensitive files of the site with dummies. Never on Production')]
class SanitizeFilesCommand extends VortexCommand {

  use FilesSanitizerTrait;

  /**
   * {@inheritdoc}
   */
  protected function collectFacts(): Facts {
    $location = Location::detect($this->variables->all());

    // Production is refused, so its files are not read.
    return new Facts(Operation::Sanitize, $location, dataset: Dataset::Files, hasData: $location !== Location::Production && !(new FileTree($this->getLayout()))->isEmpty());
  }

  /**
   * Finds the files of the site.
   *
   * @return \DrevOps\VortexTooling\Files\FilesLayout
   *   Where they are. Image styles are included, because they show the images.
   */
  protected function getLayout(): FilesLayout {
    return FilesLayout::create($this->variables);
  }

  /**
   * {@inheritdoc}
   */
  protected function explain(Decision $decision): string {
    return $decision->reason === Reason::NoData ? 'The site has no files to sanitize.' : parent::explain($decision);
  }

  /**
   * {@inheritdoc}
   */
  protected function handle(): void {
    $layout = $this->getLayout();
    // A site can have only private files.
    $dir = is_dir($layout->publicDir) ? $layout->publicDir : $layout->privateDir;
    $contract = new Contract($dir . ' exists', static fn(): bool => is_dir($dir), ['VORTEX_STEP_DIR' => $layout->publicDir]);

    $this->step('sanitize-files', sprintf('Replace the sensitive files in %s with dummies', $layout->publicDir), fn() => SignalGuard::run(fn() => $this->sanitize($layout)), changes: 'the files of the site', contract: $contract);
  }

  /**
   * Replaces the files.
   *
   * @param \DrevOps\VortexTooling\Files\FilesLayout $layout
   *   Where the files are.
   */
  protected function sanitize(FilesLayout $layout): void {
    try {
      $this->createFilesSanitizer($layout)->sanitizeInPlace();
    }
    catch (\RuntimeException $exception) {
      throw new \RuntimeException($exception->getMessage() . ' Some files can still be real. Run the command again.', 0, $exception);
    }

    $tree = new FileTree($layout);
    iterator_count($tree->find());

    if ($tree->countLinks() > 0) {
      $this->printNote(sprintf('Links left as they are: %d. The files behind them can be real.', $tree->countLinks()));
    }
  }

}

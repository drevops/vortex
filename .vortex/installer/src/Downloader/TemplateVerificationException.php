<?php

declare(strict_types=1);

namespace DrevOps\VortexInstaller\Downloader;

/**
 * Thrown when a signed template package fails its checksum or signature check.
 */
class TemplateVerificationException extends \RuntimeException {}

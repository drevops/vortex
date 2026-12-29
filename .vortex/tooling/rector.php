<?php

/**
 * @file
 * Rector configuration.
 *
 * Usage:
 * ./vendor/bin/rector process .
 *
 * @see https://github.com/palantirnet/drupal-rector/blob/main/rector.php
 */

declare(strict_types=1);

use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodingStyle\Rector\Catch_\CatchExceptionNameMatchingTypeRector;
use Rector\CodingStyle\Rector\ClassMethod\NewlineBeforeNewAssignSetRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\RemoveAlwaysTrueIfConditionRector;
use Rector\DeadCode\Rector\Plus\RemoveDeadZeroAndOneOperationRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Switch_\ChangeSwitchToMatchRector;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Privatization\Rector\MethodCall\PrivatizeLocalGetterToPropertyRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;

return RectorConfig::configure()
  ->withPaths([
    __DIR__ . '/check-no-exit.php',
    __DIR__ . '/src/Application.php',
    __DIR__ . '/src/AuditSarif.php',
    __DIR__ . '/src/CodeImages.php',
    __DIR__ . '/src/Command',
    __DIR__ . '/src/ComposeProject.php',
    __DIR__ . '/src/Curl.php',
    __DIR__ . '/src/DataStream.php',
    __DIR__ . '/src/DatabaseContainer.php',
    __DIR__ . '/src/DatabaseImage.php',
    __DIR__ . '/src/Decision',
    __DIR__ . '/src/Directory.php',
    __DIR__ . '/src/DockerImages.php',
    __DIR__ . '/src/DockerLogin.php',
    __DIR__ . '/src/DotEnv.php',
    __DIR__ . '/src/EnvironmentName.php',
    __DIR__ . '/src/Environments.php',
    __DIR__ . '/src/EnvironmentTypeDetector.php',
    __DIR__ . '/src/FtpClient.php',
    __DIR__ . '/src/GitSsh.php',
    __DIR__ . '/src/HostingCli',
    __DIR__ . '/src/HostingEnvironment.php',
    __DIR__ . '/src/HttpClient.php',
    __DIR__ . '/src/HttpResponse.php',
    __DIR__ . '/src/ImageDetails.php',
    __DIR__ . '/src/ImageReference.php',
    __DIR__ . '/src/LagoonWebhook.php',
    __DIR__ . '/src/NamePatterns.php',
    __DIR__ . '/src/Notify',
    __DIR__ . '/src/Questions.php',
    __DIR__ . '/src/Redactor.php',
    __DIR__ . '/src/Registry',
    __DIR__ . '/src/Remote',
    __DIR__ . '/src/S3Client.php',
    __DIR__ . '/src/Setting.php',
    __DIR__ . '/src/Settings.php',
    __DIR__ . '/src/SshClient.php',
    __DIR__ . '/src/SshKey.php',
    __DIR__ . '/src/StartupCheck.php',
    __DIR__ . '/src/Step.php',
    __DIR__ . '/src/TemporaryDirectory.php',
    __DIR__ . '/src/Tool.php',
    __DIR__ . '/src/ToolDownloader.php',
    __DIR__ . '/src/Variable.php',
    __DIR__ . '/src/Variables.php',
    __DIR__ . '/src/detect-environment-type.php',
    __DIR__ . '/src/vortex',
    __DIR__ . '/src/vortex-notify',
    __DIR__ . '/src/vortex-notify-email',
    __DIR__ . '/src/vortex-notify-github',
    __DIR__ . '/src/vortex-notify-jira',
    __DIR__ . '/src/vortex-notify-newrelic',
    __DIR__ . '/src/vortex-notify-slack',
    __DIR__ . '/src/vortex-notify-webhook',
    __DIR__ . '/playground',
    __DIR__ . '/tests',
  ])
  ->withSkip([
    // Specific rules to skip based on project coding standards.
    CatchExceptionNameMatchingTypeRector::class,
    ChangeSwitchToMatchRector::class,
    InlineArrayReturnAssignRector::class,
    NewlineBeforeNewAssignSetRector::class,
    PrivatizeFinalClassMethodRector::class,
    PrivatizeFinalClassPropertyRector::class,
    PrivatizeLocalGetterToPropertyRector::class,
    RemoveAlwaysTrueIfConditionRector::class,
    RemoveDeadZeroAndOneOperationRector::class,
    SimplifyEmptyCheckOnEmptyArrayRector::class,
    StringClassNameToClassConstantRector::class,
    // The message of a process timeout has the full command line, with any
    // secret in it, and Symfony Console prints previous exceptions too.
    ThrowWithPreviousExceptionRector::class => [
      __DIR__ . '/src/HostingCli/HostingCli.php',
    ],
    // Directories to skip.
    '*/vendor/*',
    '*/node_modules/*',
  ])
  // PHP version upgrade sets - modernizes syntax to PHP 8.3.
  // Includes all rules from PHP 5.3 through 8.3.
  ->withPhpSets(php83: TRUE)
  // Code quality improvement sets.
  ->withPreparedSets(
    codeQuality: TRUE,
    codingStyle: TRUE,
    deadCode: TRUE,
    naming: TRUE,
    privatization: TRUE,
    typeDeclarations: TRUE,
  )
  ->withFileExtensions([
    'php',
    'inc',
  ])
  // Import configuration.
  ->withImportNames(importNames: FALSE, importDocBlockNames: FALSE);

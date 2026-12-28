<?php

/**
 * @file
 * FTP server for tests: 1 client at a time, no encryption.
 *
 * Usage: php ftp-server.php <address> <directory>
 *
 * Prints each command that it receives. The login is 'user' and 'pass'. Only
 * the first half of a file is sent or received when a file with the same name
 * and '.cut' at the end exists. A file is not renamed over another one. Nothing
 * gets the name of a file that has a '.locked' one next to it, and an upload
 * does not get the name of a file that has a '.refused' one. The time of a file
 * that has a '.timeless' one is not known.
 */

declare(strict_types=1);

/**
 * The command line.
 *
 * @var list<string> $arguments
 */
$arguments = $_SERVER['argv'] ?? [];
[, $address, $root] = $arguments;

$server = stream_socket_server('tcp://' . $address);
$data_server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === FALSE || $data_server === FALSE) {
  exit(1);
}

$data_name = (string) stream_socket_get_name($data_server, FALSE);
$data_port = substr($data_name, (int) strrpos($data_name, ':') + 1);

print 'started' . PHP_EOL;

while ($client = stream_socket_accept($server, -1)) {
  $dir = '';
  $user = '';
  $renamed = '';
  $reply = static fn(string $line): int|false => fwrite($client, $line . "\r\n");

  // The client waits for the end of the data connection.
  $send = static function (string $data) use ($data_server, $reply): void {
    $reply('150 Sending');
    $connection = stream_socket_accept($data_server, 5);

    if ($connection !== FALSE) {
      fwrite($connection, $data);
      fclose($connection);
    }

    $reply('226 Sent');
  };

  $reply('220 Ready');

  while (($line = fgets($client)) !== FALSE) {
    [$command, $argument] = explode(' ', rtrim($line), 2) + [1 => ''];
    print $command . ' ' . $argument . PHP_EOL;
    $path = $root . $dir . '/' . $argument;

    switch ($command) {
      case 'USER':
        $user = $argument;
        $reply('331 Password needed');
        break;

      case 'PASS':
        $reply($user . ':' . $argument === 'user:pass' ? '230 Logged in' : '530 Wrong login');
        break;

      case 'PWD':
        $reply('257 "/"');
        break;

      case 'CWD':
        $is_dir = is_dir($path);
        $dir .= $is_dir ? '/' . $argument : '';
        $reply($is_dir ? '250 Changed' : '550 No such directory');
        break;

      case 'TYPE':
        $reply('200 Set');
        break;

      case 'EPSV':
        $reply('229 Passive (|||' . $data_port . '|)');
        break;

      case 'NLST':
        $send(implode('', array_map(static fn(string $name): string => $name . "\r\n", array_diff(scandir($root . $dir) ?: [], ['.', '..']))));
        break;

      case 'SIZE':
        $reply(is_file($path) ? '213 ' . filesize($path) : '550 No such file');
        break;

      case 'MDTM':
        $has_time = !file_exists($path . '.timeless');
        $reply(!$has_time ? '502 Not supported' : (is_file($path) ? '213 ' . gmdate('YmdHis', (int) filemtime($path)) : '550 No such file'));
        break;

      case 'RETR':
        if (!is_file($path)) {
          $reply('550 No such file');
          break;
        }

        $data = (string) file_get_contents($path);
        $send(file_exists($path . '.cut') ? substr($data, 0, intdiv(strlen($data), 2)) : $data);
        break;

      case 'STOR':
        $reply('150 Receiving');
        $connection = stream_socket_accept($data_server, 5);
        $data = $connection === FALSE ? '' : (string) stream_get_contents($connection);

        if ($connection !== FALSE) {
          fclose($connection);
        }

        $is_cut = file_exists(preg_replace('/\.[0-9a-f]+\.uploading$/', '', $path) . '.cut');
        file_put_contents($path, $is_cut ? substr($data, 0, intdiv(strlen($data), 2)) : $data);
        $reply($is_cut ? '426 Connection closed' : '226 Received');
        break;

      case 'MKD':
        $reply(mkdir($path) ? '257 Created' : '550 Not created');
        break;

      case 'DELE':
        $is_removed = is_file($path) && unlink($path);
        $reply($is_removed ? '250 Removed' : '550 No such file');
        break;

      case 'RNFR':
        $renamed = is_file($path) ? $path : '';
        $reply($renamed === '' ? '550 No such file' : '350 Ready');
        break;

      case 'RNTO':
        $is_refused = file_exists($path . '.locked') || (str_ends_with($renamed, '.uploading') && file_exists($path . '.refused'));
        $is_renamed = $renamed !== '' && !$is_refused && !file_exists($path) && rename($renamed, $path);
        $reply($is_renamed ? '250 Renamed' : '553 Not renamed');
        break;

      case 'QUIT':
        $reply('221 Bye');
        break 2;

      default:
        $reply('502 Not supported');
    }
  }

  fclose($client);
}

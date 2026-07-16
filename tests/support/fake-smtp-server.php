<?php

declare(strict_types=1);

$port = (int) ($argv[1] ?? 0);
$outputDir = (string) ($argv[2] ?? '');
$maxMessages = max(1, (int) ($argv[3] ?? 1));
if ($port < 1024 || $port > 65535 || $outputDir === '') {
    fwrite(STDERR, "Usage: php fake-smtp-server.php PORT OUTPUT_DIR [MAX_MESSAGES]\n");
    exit(2);
}
if (!is_dir($outputDir) && !mkdir($outputDir, 0770, true) && !is_dir($outputDir)) {
    throw new RuntimeException('Unable to create SMTP output directory.');
}

$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $error);
if (!is_resource($server)) {
    throw new RuntimeException('Unable to start fake SMTP server: ' . $error, $errno);
}

$saved = 0;
while ($saved < $maxMessages && ($client = @stream_socket_accept($server, 30)) !== false) {
    fwrite($client, "220 fake-smtp.local ESMTP\r\n");
    $inData = false;
    $message = [];
    while (($line = fgets($client, 8192)) !== false) {
        $trimmed = rtrim($line, "\r\n");
        if ($inData) {
            if ($trimmed === '.') {
                $saved++;
                file_put_contents(
                    $outputDir . '/message-' . $saved . '.eml',
                    implode("\n", $message) . "\n",
                    LOCK_EX
                );
                fwrite($client, "250 2.0.0 queued\r\n");
                $inData = false;
                $message = [];
                continue;
            }
            $message[] = str_starts_with($trimmed, '..') ? substr($trimmed, 1) : $trimmed;
            continue;
        }

        $command = strtoupper(strtok($trimmed, ' ') ?: '');
        if ($command === 'EHLO' || $command === 'HELO') {
            fwrite($client, "250-fake-smtp.local\r\n250 PIPELINING\r\n");
        } elseif ($command === 'MAIL' || $command === 'RCPT' || $command === 'RSET') {
            fwrite($client, "250 2.1.0 ok\r\n");
        } elseif ($command === 'DATA') {
            $inData = true;
            fwrite($client, "354 end with <CRLF>.<CRLF>\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 2.0.0 bye\r\n");
            break;
        } else {
            fwrite($client, "250 2.0.0 ok\r\n");
        }
    }
    fclose($client);
}

fclose($server);
exit($saved === $maxMessages ? 0 : 1);

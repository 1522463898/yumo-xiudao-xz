<?php

declare(strict_types=1);

namespace Daoyou\Support;

/** 邮件发送：走 .env 配置的 SMTP（SMTP_USER / SMTP_PASS）；MAIL_MODE=log 时只写日志，便于本地调试。 */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $mode = strtolower(\Daoyou\Core\Config::string('MAIL_MODE', 'smtp'));

        if ($mode === 'smtp') {
            $host = MailSecret::host();
            $port = (int) \Daoyou\Core\Config::string('SMTP_PORT', '465');
            $user = MailSecret::user();
            $pass = MailSecret::pass();
            if ($host !== '' && $user !== '' && $pass !== '') {
                return self::smtp($host, $port, $user, $pass, $to, $subject, $body);
            }
        }

        return self::log($to, $subject, $body);
    }

    private static function log(string $to, string $subject, string $body): bool
    {
        $dir = BASE_PATH . '/storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf(
            "[%s] to=%s subject=%s\n%s\n%s\n",
            date('Y-m-d H:i:s'),
            $to,
            $subject,
            $body,
            str_repeat('-', 60)
        );
        return (bool) @file_put_contents($dir . '/mail.log', $line, FILE_APPEND | LOCK_EX);
    }

    private static function smtp(
        string $host,
        int $port,
        string $user,
        string $pass,
        string $to,
        string $subject,
        string $body
    ): bool {
        $errno = 0;
        $errstr = '';
        // 465 走 SSL，587/25 走明文后在 EHLO 后 STARTTLS
        $scheme = $port === 465 ? 'ssl' : 'tcp';
        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $scheme, $host, $port),
            $errno,
            $errstr,
            20
        );
        if (!is_resource($socket)) {
            return self::fail($to, $subject, $body, "connect: {$errstr} ({$errno})");
        }
        stream_set_timeout($socket, 20);

        $read = static function () use ($socket): string {
            $out = '';
            while (($line = fgets($socket)) !== false) {
                $out .= $line;
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }
            return $out;
        };
        $write = static function (string $data) use ($socket): void {
            fwrite($socket, $data);
        };
        $code = static function (string $response): int {
            return preg_match('/^(\d{3})/', trim($response), $m) === 1 ? (int) $m[1] : 0;
        };

        if ($code($read()) !== 220) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'greeting rejected');
        }

        $write('EHLO ' . self::ehloName() . "\r\n");
        $ehlo = $read();
        if ($code($ehlo) !== 250) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'EHLO rejected: ' . trim($ehlo));
        }

        if ($scheme === 'tcp' && stripos($ehlo, 'STARTTLS') !== false) {
            $write("STARTTLS\r\n");
            if ($code($read()) !== 220) {
                fclose($socket);
                return self::fail($to, $subject, $body, 'STARTTLS rejected');
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return self::fail($to, $subject, $body, 'TLS handshake failed');
            }
            $write('EHLO ' . self::ehloName() . "\r\n");
            $read();
        }

        $write("AUTH LOGIN\r\n");
        $read();
        $write(base64_encode($user) . "\r\n");
        $read();
        $write(base64_encode($pass) . "\r\n");
        $auth = $read();
        if ($code($auth) !== 235) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'AUTH failed: ' . trim($auth));
        }

        $from = trim(\Daoyou\Core\Config::string('MAIL_FROM'));
        if ($from === '') {
            $from = $user; // 163 要求发件人必须等于认证用户
        }
        $write('MAIL FROM:<' . $from . ">\r\n");
        $mailFrom = $read();
        if ($code($mailFrom) !== 250) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'MAIL FROM rejected: ' . trim($mailFrom) . ' | from=' . $from);
        }
        $write('RCPT TO:<' . $to . ">\r\n");
        $rcpt = $read();
        if (!in_array($code($rcpt), [250, 251], true)) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'RCPT TO rejected: ' . trim($rcpt));
        }
        $write("DATA\r\n");
        if ($code($read()) !== 354) {
            fclose($socket);
            return self::fail($to, $subject, $body, 'DATA rejected');
        }

        $domain = substr($from, (int) strrpos($from, '@') + 1) ?: 'localhost';
        $headers = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode('域魔修道·XZ') . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
        ];
        $payload = implode("\r\n", $headers) . "\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        $write($payload . "\r\n.\r\n");
        $sent = $read();
        $write("QUIT\r\n");
        fclose($socket);

        if ($code($sent) !== 250) {
            return self::fail($to, $subject, $body, 'message rejected: ' . trim($sent));
        }
        return true;
    }

    private static function ehloName(): string
    {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? '');
        return $host !== '' && $host !== 'localhost' ? $host : 'localhost.localdomain';
    }

    /** 发信失败：留痕并回退到日志，便于排查。 */
    private static function fail(string $to, string $subject, string $body, string $reason): bool
    {
        self::log($to, $subject, "[SMTP FAILED] {$reason}\n" . $body);
        return false;
    }
}

<?php

namespace App\Services\Mail;

use Throwable;

/** Turns a mail exception into words an administrator can act on, without server transcripts or credentials. */
final class MailFailure
{
    public static function describe(Throwable $e): string
    {
        $raw = $e->getMessage();
        $code = preg_match('/got code "(\d{3})"/', $raw, $match) ? " (server code {$match[1]})" : '';

        return match (true) {
            (bool) preg_match('/failed to authenticate|"53[45]"/i', $raw) => "The mail server refused the username or password{$code}. Some providers need an app password instead of the normal one.",
            (bool) preg_match('/getaddrinfo|Name or service|No such host/i', $raw) => 'The mail server address was not found. Check the SMTP host.',
            (bool) preg_match('/STARTTLS|TLS required|enable_crypto|certificate|SSL operation|SSL routines|wrong version number/i', $raw) => 'A secure connection could not be made. Check the encryption type and port.',
            (bool) preg_match('/Connection could not be established|timed out|refused|Connection to .* (closed|lost)/i', $raw) => 'The mail server could not be reached. Check the host, port and firewall.',
            str_contains($raw, 'got code "530"') => "The mail server wants a sign-in before it accepts email{$code}. Enter the SMTP username and password and save them, then test again.",
            $code !== '' => "The mail server rejected the message{$code}. Check the sender and recipient addresses.",
            default => 'The email could not be sent. Check the email settings.',
        };
    }
}

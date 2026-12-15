<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Effects;

use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;
use Shirakaba\Mailer\Email;
use Shirakaba\Mailer\Mailer;
use Shirakaba\MailerQueue\QueuedMailer;

function effects(Writer $db, Mailer $mailer, QueuedMailer $queued, Email $email): void
{
    $mailer->send($email);
    $db->transaction(static function (Writer $db) use ($mailer, $queued, $email): void {
        $db->execute('UPDATE accounts SET balance = 0');
        $mailer->send($email);
        $queued->send($email);
        $db->afterCommit(static fn () => $mailer->send($email));
        $db->transaction(static fn () => mail('a@example.com', 'subject', 'body'));
    });
}

function insideATransaction(Transaction $tx, Mailer $mailer, Email $email): void
{
    $mailer->send($email);
    $tx->afterCommit(static function () use ($mailer, $email): void {
        $mailer->send($email);
    });
}

function outside(Writer $db, Mailer $mailer, Email $email): void
{
    $db->transaction(static fn (Transaction $tx) => $tx->execute('DELETE FROM drafts'));
    $mailer->send($email);
}

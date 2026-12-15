<?php

declare(strict_types=1);

namespace Teams;

use PDO;
use Shirakaba\Database\Database;
use Shirakaba\Mailer\NullMailer;
use Shirakaba\MailerQueue\MailJobs;
use Shirakaba\Queue\DatabaseQueue;
use Shirakaba\Queue\Jobs;

/**
 * Builds the services the application runs on. phpstan.neon lists this file in
 * shirakaba.wiringPaths: it is where PDO is created, and the rest of src/ uses the framework.
 */
final readonly class Wiring
{
    public static function database(): Database
    {
        return new Database(static fn (): PDO => PDO::connect('sqlite:' . dirname(__DIR__) . '/teams.sqlite'));
    }

    /**
     * Jobs on the database queue. Mail is queued with the writes that cause it; this template
     * registers a NullMailer to deliver it, so replace it with an SmtpTransport to send.
     */
    public static function jobs(Database $database): Jobs
    {
        $jobs = new Jobs(new DatabaseQueue($database));
        MailJobs::register($jobs, new NullMailer());

        return $jobs;
    }
}

<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\Permit;
use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Database\Transaction;
use Shirakaba\Mailer\Address;
use Shirakaba\Mailer\Email;
use Shirakaba\MailerQueue\QueuedMailer;
use Shirakaba\Orm\Entities;
use Shirakaba\Queue\Jobs;

/**
 * Payments of orders. Paying takes a Transaction, so the payment, the order's new status and the
 * queued confirmation commit or roll back together, and a Permit, so it cannot run without PayOrder.
 */
final readonly class Payments
{
    /** Larger amounts are refused; the refusal comes after the confirmation was queued, as a late failure would. */
    public const int LIMIT = 100_000;

    /**
     * @param Permit<Order, PayOrder> $permit
     * @return array{order: int, amount: int, status: string}
     */
    public static function pay(Permit $permit, int $amount, Transaction $tx, Jobs $jobs): array
    {
        $order = $permit->resource;
        $scope = new InOrganisation($order->organisation);
        if ($order->status !== 'open') {
            throw new HttpFailure(409, 'The order is not open.');
        }
        if ($amount <= 0 || $order->id === null) {
            throw new HttpFailure(400, 'The amount must be positive.');
        }
        Entities::insert(new Payment($order->organisation, $order->id, $amount), $tx, scopes: [$scope]);
        Entities::update(Entities::change($order, ['status' => 'paid']), $tx, scopes: [$scope]);
        new QueuedMailer($jobs, $tx)->send(new Email(
            new Address('orders@teams.example'),
            [new Address('billing@teams.example')],
            'Payment received',
            sprintf('Order %d (%s) was paid: %d.', $order->id, $order->title, $amount),
        ));
        if ($amount > self::LIMIT) {
            throw new HttpFailure(422, sprintf('Payments above %d are refused.', self::LIMIT));
        }

        return ['order' => $order->id, 'amount' => $amount, 'status' => 'paid'];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

/**
 * The application the examples of the README and the Boost files belong to. PHPStan reads it, and no test runs it.
 *
 * @property int $id
 * @property int $total
 * @property string $status
 * @property string $payment_id
 * @property string|null $payment_intent_id
 * @property string|null $checkout_session_id
 */
final class Order extends Model {}

/**
 * @property string $payment_method_id
 */
final class User extends Authenticatable
{
    use HasPayrexCustomer;
}

/**
 * @property int $id
 * @property string $payrex_secret_key
 */
final class Tenant extends Model {}

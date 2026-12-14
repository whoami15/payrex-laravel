<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

final class MerchantWithCustomColumn extends Model
{
    use HasPayrexCustomer;

    protected $table = 'merchants';

    protected $guarded = [];

    public function payrexCustomerIdColumn(): string
    {
        return 'prx_id';
    }
}

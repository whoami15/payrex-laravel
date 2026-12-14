<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

final class UserWithPayrexCustomer extends Model
{
    use HasPayrexCustomer;

    protected $table = 'users';

    protected $guarded = [];
}

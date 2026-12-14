<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

final class SoftDeletingUser extends Model
{
    use HasPayrexCustomer;
    use SoftDeletes;

    protected $table = 'users';

    protected $guarded = [];
}

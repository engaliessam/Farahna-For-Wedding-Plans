<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;

/**
 * Base controller. All API controllers (App\Http\Controllers\Api\*) extend
 * this. Includes the authorization + validation helper traits so
 * $this->authorize() and $this->validate() are available if needed.
 */
abstract class Controller
{
    use AuthorizesRequests, ValidatesRequests;
}

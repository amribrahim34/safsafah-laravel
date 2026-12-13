<?php

namespace App\Exceptions;

use RuntimeException;

/** The carrier refused the request or could not be used. Nothing was created on their side. */
class ShippingException extends RuntimeException {}

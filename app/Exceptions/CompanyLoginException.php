<?php

namespace App\Exceptions;

use RuntimeException;

/** A failed Microsoft 365 / Google login; the message is shown to the user. */
class CompanyLoginException extends RuntimeException {}

<?php

namespace App\Domain\Cases\Exceptions;

use RuntimeException;

class StaleCaseVersion extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This case changed after you opened it. Refresh before applying your change.');
    }
}

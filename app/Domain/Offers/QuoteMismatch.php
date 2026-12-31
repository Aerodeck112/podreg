<?php

namespace App\Domain\Offers;

use RuntimeException;

/** The automatic draft would not carry exactly the figures of the recorded quote. */
class QuoteMismatch extends RuntimeException {}

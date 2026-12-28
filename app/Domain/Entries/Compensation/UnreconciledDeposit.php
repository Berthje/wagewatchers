<?php

declare(strict_types=1);

namespace App\Domain\Entries\Compensation;

use DomainException;

final class UnreconciledDeposit extends DomainException {}

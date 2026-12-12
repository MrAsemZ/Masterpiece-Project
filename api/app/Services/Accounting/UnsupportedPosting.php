<?php

namespace App\Services\Accounting;

use Illuminate\Validation\ValidationException;

// Only this validation failure can be skipped inside a bulk approval.
// A broken ledger or failed database write must still stop the entire batch.
class UnsupportedPosting extends ValidationException
{
}

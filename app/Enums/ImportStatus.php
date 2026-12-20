<?php

namespace App\Enums;

enum ImportStatus: string
{
    /** Queued, not started yet. */
    case Pending = 'pending';

    /** The file is being split and its chunks imported. */
    case Processing = 'processing';

    /** Every chunk ran. Rejected rows, if any, are listed on the import. */
    case Completed = 'completed';

    /** The file could not be imported; failure_reason says why. */
    case Failed = 'failed';
}

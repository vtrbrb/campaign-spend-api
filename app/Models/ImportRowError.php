<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * A row an import rejected, and why.
 */
#[Fillable(['import_id', 'row', 'message'])]
#[WithoutTimestamps]
class ImportRowError extends Model {}

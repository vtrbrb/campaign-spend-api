<?php

namespace App\Imports;

use Exception;

/**
 * A CSV row that cannot be imported. The message is written for the person
 * fixing the file.
 */
final class InvalidRow extends Exception {}

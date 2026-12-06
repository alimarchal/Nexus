<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A workflow rule stopped an action (wrong stage, missing reason, maker-checker, open observations ...). The message
 * is written for the user and is shown as-is.
 */
class WorkflowException extends RuntimeException {}

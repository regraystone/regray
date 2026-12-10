<?php

namespace App\Services\Assistant\Tools;

use RuntimeException;

/** A lookup's input that does not make sense; its message goes back to the model. */
class ToolInputException extends RuntimeException {}

<?php

namespace App\Modules\Language\Support;

use RuntimeException;

/** Thrown inside an import rehearsal to roll back its savepoint on purpose. */
final class RehearsalRolledBack extends RuntimeException {}

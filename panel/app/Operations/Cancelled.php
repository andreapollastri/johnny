<?php

namespace App\Operations;

use RuntimeException;

/** Whoever started the operation (or an admin) stopped it. */
class Cancelled extends RuntimeException {}

<?php

namespace App\Git;

use RuntimeException;

/** A problem reading, writing or syncing the inventory, worded for the admin. */
final class GitException extends RuntimeException {}

<?php

namespace App\Scripts;

/** Anything that stops a script run before or while it starts, with a message that is safe to show. */
class ScriptException extends \RuntimeException {}

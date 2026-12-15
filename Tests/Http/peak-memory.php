<?php

declare(strict_types=1);

// Prepended to public/index.php run on the command line by performance.test.ts:
// writes the peak memory of the request to STDERR when PHP shuts down.
register_shutdown_function(static function (): void {
    fwrite(STDERR, 'peak_memory=' . memory_get_peak_usage() . PHP_EOL);
});

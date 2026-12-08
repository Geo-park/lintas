<?php

namespace App\Support;

use Closure;

/**
 * Isolated dependency-injected fault-injection seam for testing Stage 4C.3 reliability boundaries.
 *
 * Replaces static mutable hooks to eliminate cross-test contamination.
 * In normal production requests, all callbacks remain null (no-op).
 *
 * @internal Only intended for automated reliability and concurrency testing.
 */
class IssuanceFaultSeam
{
    public function __construct(
        public ?Closure $onStagingWrite = null,
        public ?Closure $onBeforePublication = null,
        public ?Closure $onAfterPublication = null,
        public ?Closure $onBeforeCommit = null,
        public ?Closure $onCommitBoundary = null,
        public ?Closure $onAfterCommit = null,
    ) {}
}

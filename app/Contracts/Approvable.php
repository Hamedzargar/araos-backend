<?php

namespace App\Contracts;

/**
 * Contract for any model that can be submitted through the approval workflow.
 */
interface Approvable
{
    /**
     * The approval context string (e.g. `supplier`) used to resolve the
     * ordered step configuration from config/approvals.php.
     */
    public function approvalContext(): string;

    /**
     * Callback executed when every step of the request is approved.
     */
    public function onApproved(): void;

    /**
     * Callback executed when any step of the request is rejected.
     */
    public function onRejected(string $reason): void;
}

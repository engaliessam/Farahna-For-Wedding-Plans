<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

/**
 * Ownership/role authorization for vendor-owned resources (Deliverable 3 §12).
 * Use in controllers via $this->authorize('manage', $vendor) or Gate checks.
 */
class VendorPolicy
{
    /** Admins can do anything. */
    public function before(User $user): ?bool
    {
        return $user->role === 'admin' ? true : null;
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $user->id === $vendor->user_id;
    }

    /** Manage media, packages, availability, inquiries, etc. */
    public function manage(User $user, Vendor $vendor): bool
    {
        return $user->id === $vendor->user_id;
    }

    /** PR agents + the owner can view the console. */
    public function view(User $user, Vendor $vendor): bool
    {
        return $user->id === $vendor->user_id || $user->role === 'pr_agent';
    }
}

<?php

namespace App\Http\Traits;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Lets a regular (non-admin) user confirm or refuse an item (asset, tool, tax token...)
 * that is assigned to them, without granting them the general "update" permission.
 */
trait AuthorizesAssigneeActions
{
    /**
     * Request keys a regular user may send when confirming/refusing an assignment.
     * Everything else is stripped so the controller cannot mass-assign other columns.
     */
    protected static $assigneeAllowedFields = ['assigned_status', 'reason', 'send_accept', 'assets', 'tools', 'tax_tokens'];

    /**
     * Users with the normal update permission pass straight through. Other users may only
     * accept/reject items assigned to themselves, and only the assignee fields are kept.
     *
     * @param  iterable<Model|null>  $items
     *
     * @throws AuthorizationException
     */
    protected function authorizeUpdateOrAssignee(Request $request, string $class, iterable $items): void
    {
        if (Gate::allows('update', $class)) {
            return;
        }

        $allowedStatuses = [
            config('enum.assigned_status.ACCEPT'),
            config('enum.assigned_status.REJECT'),
        ];
        if (! in_array((int) $request->input('assigned_status'), $allowedStatuses, true)) {
            throw new AuthorizationException();
        }

        $hasItem = false;
        foreach ($items as $item) {
            $hasItem = true;
            if (! $item || ! $this->isAssignedToCurrentUser($item)) {
                throw new AuthorizationException();
            }
        }
        if (! $hasItem) {
            throw new AuthorizationException();
        }

        $request->replace($request->only(static::$assigneeAllowedFields));
    }

    /**
     * Whether the item is currently assigned to the authenticated user.
     */
    protected function isAssignedToCurrentUser(Model $item): bool
    {
        if (! Auth::check() || (int) $item->assigned_to !== (int) Auth::id()) {
            return false;
        }

        // Assets can also be assigned to locations/assets; only user assignments count.
        $type = $item->getAttribute('assigned_type');

        return $type === null || $type === User::class;
    }
}

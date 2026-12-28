<?php

namespace App\Support;

use App\Enums\ProductType;
use App\Models\Admin;
use App\Models\Inquiry;
use App\Models\PriceInquiryRequest;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SupplyAccess
{
    public const OFFICER = 'supply.officer';

    public const PRINTED_OFFICER = 'supply.printed-officer';

    public const MANAGER = 'supply.manager';

    public const PRINTED_MANAGER = 'supply.printed-manager';

    public const SETTINGS_VIEW = 'supply.settings.view';

    public const SETTINGS_MANAGE = 'supply.settings.manage';

    /**
     * @return array<int, string>
     */
    public static function permissions(): array
    {
        return [
            self::OFFICER,
            self::PRINTED_OFFICER,
            self::MANAGER,
            self::PRINTED_MANAGER,
        ];
    }

    public static function isSuperAdmin(Admin $admin): bool
    {
        return $admin->hasRole('super-admin');
    }

    /**
     * @return Collection<int, string>
     */
    public static function permissionNames(Admin $admin): Collection
    {
        return $admin->getAllPermissions()->pluck('name');
    }

    public static function hasPermission(Admin $admin, string $permission): bool
    {
        return self::permissionNames($admin)->contains($permission);
    }

    public static function hasAny(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return true;
        }

        return self::permissionNames($admin)->intersect(self::permissions())->isNotEmpty();
    }

    public static function isManager(Admin $admin): bool
    {
        return self::isSuperAdmin($admin) || self::hasPermission($admin, self::MANAGER);
    }

    public static function isPrintedManager(Admin $admin): bool
    {
        return self::hasPermission($admin, self::PRINTED_MANAGER);
    }

    public static function isOfficer(Admin $admin): bool
    {
        return self::hasPermission($admin, self::OFFICER);
    }

    public static function isPrintedOfficer(Admin $admin): bool
    {
        return self::hasPermission($admin, self::PRINTED_OFFICER);
    }

    public static function isSupplyManager(Admin $admin): bool
    {
        return self::isManager($admin) || self::isPrintedManager($admin);
    }

    public static function isSupplyOfficer(Admin $admin): bool
    {
        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    /**
     * Officers cannot choose the supplier's assigned admin: it is derived from
     * the acting officer. Managers (and super-admins) can still choose.
     */
    public static function autoAssignsSupplierAdmin(Admin $admin): bool
    {
        if (self::isManager($admin) || self::isPrintedManager($admin)) {
            return false;
        }

        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    public static function matchesPrintedSupplier(Admin $admin, bool $isPrintedOnly): bool
    {
        $permissions = self::permissionNames($admin);

        if ($isPrintedOnly) {
            return $permissions->contains(self::PRINTED_OFFICER);
        }

        return $permissions->contains(self::OFFICER)
            && ! $permissions->contains(self::PRINTED_OFFICER);
    }

    public static function isPrintedOnly(Admin $admin): bool
    {
        if (self::isSuperAdmin($admin)) {
            return false;
        }

        return (self::isPrintedManager($admin) || self::isPrintedOfficer($admin))
            && ! (self::isManager($admin) || self::isOfficer($admin));
    }

    public static function canSeePrinted(Admin $admin): bool
    {
        return self::hasAny($admin);
    }

    public static function canSeeNonPrinted(Admin $admin): bool
    {
        return self::isSuperAdmin($admin) || self::isManager($admin) || self::isOfficer($admin);
    }

    public static function scopeSuppliers(Builder $query, Admin $admin): Builder
    {
        if (! self::hasAny($admin)) {
            return $query;
        }

        if (self::isManager($admin)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($admin) {
            $added = false;

            if (self::isPrintedManager($admin)) {
                $q->orWhere('is_printed_only', true);
                $added = true;
            }

            if (self::isOfficer($admin)) {
                $q->orWhere('assigned_admin_id', $admin->id);
                $added = true;
            }

            if (self::isPrintedOfficer($admin)) {
                $q->orWhere(fn (Builder $inner) => $inner
                    ->where('assigned_admin_id', $admin->id)
                    ->where('is_printed_only', true));
                $added = true;
            }

            if (! $added) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function scopeInquiries(Builder $query, Admin $admin): Builder
    {
        if (! self::hasAny($admin)) {
            return $query;
        }

        if (self::isManager($admin)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($admin) {
            $added = false;

            if (self::isPrintedManager($admin)) {
                $q->orWhereHas('product', fn (Builder $product) => $product
                    ->where('product_type', ProductType::Printed->value));
                $added = true;
            }

            if (self::isOfficer($admin)) {
                $q->orWhereHas('product.suppliers', fn (Builder $supplier) => $supplier
                    ->where('suppliers.assigned_admin_id', $admin->id));
                $added = true;
            }

            if (self::isPrintedOfficer($admin)) {
                $q->orWhereHas('product', fn (Builder $product) => $product
                    ->where('product_type', ProductType::Printed->value)
                    ->whereHas('suppliers', fn (Builder $supplier) => $supplier
                        ->where('suppliers.assigned_admin_id', $admin->id)));
                $added = true;
            }

            if (! $added) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function scopeSupplyOrders(Builder $query, Admin $admin): Builder
    {
        if (! self::hasAny($admin)) {
            return $query;
        }

        if (self::isManager($admin)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($admin) {
            $added = false;

            if (self::isPrintedManager($admin)) {
                $q->orWhereHas('component.product', fn (Builder $product) => $product
                    ->where('product_type', ProductType::Printed->value));
                $added = true;
            }

            if (self::isOfficer($admin)) {
                $q->orWhereHas('supplier', fn (Builder $supplier) => $supplier
                    ->where('suppliers.assigned_admin_id', $admin->id));
                $added = true;
            }

            if (self::isPrintedOfficer($admin)) {
                $q->orWhere(function (Builder $inner) use ($admin) {
                    $inner->whereHas('supplier', fn (Builder $supplier) => $supplier
                        ->where('suppliers.assigned_admin_id', $admin->id))
                        ->whereHas('component.product', fn (Builder $product) => $product
                            ->where('product_type', ProductType::Printed->value));
                });
                $added = true;
            }

            if (! $added) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function canViewSuppliers(Admin $admin): bool
    {
        return self::hasAny($admin);
    }

    public static function canViewSupplier(Admin $admin, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        if (self::isPrintedManager($admin) && $supplier->is_printed_only) {
            return true;
        }

        if (self::isOfficer($admin) && $supplier->assigned_admin_id === $admin->id) {
            return true;
        }

        if (self::isPrintedOfficer($admin)
            && $supplier->assigned_admin_id === $admin->id
            && $supplier->is_printed_only) {
            return true;
        }

        return false;
    }

    public static function canCreateSupplier(Admin $admin): bool
    {
        return self::hasAny($admin);
    }

    public static function canUpdateSupplier(Admin $admin, Supplier $supplier): bool
    {
        return self::canViewSupplier($admin, $supplier);
    }

    public static function canDeleteSupplier(Admin $admin, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        return self::isPrintedManager($admin) && $supplier->is_printed_only;
    }

    public static function canEditAssignedAdmin(Admin $admin): bool
    {
        return self::isManager($admin) || self::isPrintedManager($admin);
    }

    public static function canViewSupplierAccounting(Admin $admin, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return true;
        }

        return self::canViewSupplier($admin, $supplier);
    }

    public static function canDecideSupplierApproval(Admin $admin, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        if (self::isPrintedManager($admin)) {
            return $supplier->is_printed_only;
        }

        return false;
    }

    public static function canViewInquiry(Admin $admin, Inquiry $inquiry): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        $product = $inquiry->product;
        $isPrinted = $product?->product_type === ProductType::Printed;

        if (self::isPrintedManager($admin) && $isPrinted) {
            return true;
        }

        $assigned = $product?->suppliers()
            ->where('suppliers.assigned_admin_id', $admin->id)
            ->exists() ?? false;

        if (self::isOfficer($admin) && $assigned) {
            return true;
        }

        if (self::isPrintedOfficer($admin) && $assigned && $isPrinted) {
            return true;
        }

        return false;
    }

    public static function canAssignInquirySuppliers(Admin $admin, Inquiry $inquiry): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        return self::isPrintedManager($admin)
            && $inquiry->product?->product_type === ProductType::Printed;
    }

    public static function canSaveInquiryPricing(Admin $admin, Inquiry $inquiry, ?Supplier $supplier): bool
    {
        if (! self::hasAny($admin) || ! $supplier) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return $supplier->assigned_admin_id === null
                || $supplier->assigned_admin_id === $admin->id;
        }

        if ($supplier->assigned_admin_id !== $admin->id) {
            return false;
        }

        $isPrinted = $inquiry->product?->product_type === ProductType::Printed;

        if (self::isPrintedOnly($admin) && ! $isPrinted) {
            return false;
        }

        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    public static function canFinalizeInquiryPricing(Admin $admin, Inquiry $inquiry): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isSuperAdmin($admin)) {
            return self::hasUnassignedOrOwnSupplier($admin, $inquiry);
        }

        $isPrinted = $inquiry->product?->product_type === ProductType::Printed;

        if (self::isPrintedOnly($admin) && ! $isPrinted) {
            return false;
        }

        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    public static function canApproveInquiry(Admin $admin, Inquiry $inquiry): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        return self::isPrintedManager($admin)
            && $inquiry->product?->product_type === ProductType::Printed;
    }

    public static function canRejectAllInquiry(Admin $admin, Inquiry $inquiry): bool
    {
        return self::canApproveInquiry($admin, $inquiry);
    }

    public static function canCancelInquiry(Admin $admin, Inquiry $inquiry): bool
    {
        return self::canApproveInquiry($admin, $inquiry);
    }

    public static function canActOnInquiryStage(Admin $admin, Inquiry $inquiry, string $stage): bool
    {
        if (! self::hasAny($admin)) {
            return true;
        }

        return match ($stage) {
            'assign_suppliers' => self::canAssignInquirySuppliers($admin, $inquiry),
            'pricing' => self::canActOnInquiryPricingStage($admin, $inquiry),
            'approval' => self::canApproveInquiry($admin, $inquiry),
            default => false,
        };
    }

    public static function canActOnInquiryPricingStage(Admin $admin, Inquiry $inquiry): bool
    {
        if (! self::hasAny($admin)) {
            return true;
        }

        if (self::isSuperAdmin($admin)) {
            return self::hasUnassignedOrOwnSupplier($admin, $inquiry);
        }

        $isPrinted = $inquiry->product?->product_type === ProductType::Printed;

        if (self::isPrintedOnly($admin) && ! $isPrinted) {
            return false;
        }

        if (! (self::isOfficer($admin) || self::isPrintedOfficer($admin))) {
            return false;
        }

        return $inquiry->product?->suppliers()
            ->where('suppliers.assigned_admin_id', $admin->id)
            ->exists() ?? false;
    }

    protected static function hasUnassignedOrOwnSupplier(Admin $admin, Inquiry $inquiry): bool
    {
        return $inquiry->product?->suppliers()
            ->where(function (Builder $query) use ($admin) {
                $query->whereNull('suppliers.assigned_admin_id')
                    ->orWhere('suppliers.assigned_admin_id', $admin->id);
            })
            ->exists() ?? false;
    }

    public static function canViewSupplyOrders(Admin $admin): bool
    {
        return self::hasAny($admin);
    }

    public static function canViewSupplyOrder(Admin $admin, SupplyOrder $order): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        $isPrinted = $order->component?->product?->product_type === ProductType::Printed;

        if (self::isPrintedManager($admin) && $isPrinted) {
            return true;
        }

        $assigned = $order->supplier?->assigned_admin_id === $admin->id;

        if (self::isOfficer($admin) && $assigned) {
            return true;
        }

        if (self::isPrintedOfficer($admin) && $assigned && $isPrinted) {
            return true;
        }

        return false;
    }

    public static function canActOnSupplyOrder(Admin $admin, SupplyOrder $order): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (! (self::isOfficer($admin) || self::isPrintedOfficer($admin))) {
            return false;
        }

        if ($order->supplier?->assigned_admin_id !== $admin->id) {
            return false;
        }

        if (self::isPrintedOnly($admin)
            && $order->component?->product?->product_type !== ProductType::Printed) {
            return false;
        }

        return true;
    }

    public static function canCreateSupplyOrder(Admin $admin): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    public static function canActOnSupplier(Admin $admin, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return true;
        }

        if (! (self::isOfficer($admin) || self::isPrintedOfficer($admin))) {
            return false;
        }

        if ($supplier->assigned_admin_id !== $admin->id) {
            return false;
        }

        if (self::isPrintedOnly($admin) && ! $supplier->is_printed_only) {
            return false;
        }

        return true;
    }

    public static function canManageSupplierInquiry(Admin $admin, Product $product): bool
    {
        if (self::isManager($admin)) {
            return true;
        }

        return self::isPrintedManager($admin)
            && $product->product_type === ProductType::Printed;
    }

    public static function canViewSupplySettings(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::SETTINGS_VIEW)
            || self::hasAny($admin)
            || self::hasPermission($admin, 'suppliers.view')
            || self::hasPermission($admin, 'suppliers.create')
            || self::hasPermission($admin, 'suppliers.edit')
            || self::hasPermission($admin, 'suppliers.delete');
    }

    public static function canManageSupplySettings(Admin $admin): bool
    {
        return self::isSuperAdmin($admin)
            || self::hasPermission($admin, self::SETTINGS_MANAGE);
    }

    public static function scopePriceInquiries(Builder $query, Admin $admin): Builder
    {
        if (! self::hasAny($admin)) {
            return $query;
        }

        if (self::isManager($admin)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($admin) {
            $added = false;

            if (self::isPrintedManager($admin)) {
                $q->orWhereHas('product', fn (Builder $product) => $product
                    ->where('product_type', ProductType::Printed->value));
                $added = true;
            }

            if (self::isOfficer($admin)) {
                $q->orWhereHas('quotes.supplier', fn (Builder $supplier) => $supplier
                    ->where('suppliers.assigned_admin_id', $admin->id));
                $added = true;
            }

            if (self::isPrintedOfficer($admin)) {
                $q->orWhere(function (Builder $inner) use ($admin) {
                    $inner->whereHas('product', fn (Builder $product) => $product
                        ->where('product_type', ProductType::Printed->value))
                        ->whereHas('quotes.supplier', fn (Builder $supplier) => $supplier
                            ->where('suppliers.assigned_admin_id', $admin->id));
                });
                $added = true;
            }

            if (! $added) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function canViewPriceInquiry(Admin $admin, PriceInquiryRequest $request): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        $isPrinted = $request->product?->product_type === ProductType::Printed;

        if (self::isPrintedManager($admin) && $isPrinted) {
            return true;
        }

        $assigned = $request->quotes()
            ->whereHas('supplier', fn (Builder $supplier) => $supplier
                ->where('suppliers.assigned_admin_id', $admin->id))
            ->exists();

        if (self::isOfficer($admin) && $assigned) {
            return true;
        }

        if (self::isPrintedOfficer($admin) && $assigned && $isPrinted) {
            return true;
        }

        return false;
    }

    public static function canAttachPriceInquirySupplier(Admin $admin, PriceInquiryRequest $request): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if (self::isManager($admin)) {
            return true;
        }

        return self::isPrintedManager($admin)
            && $request->product?->product_type === ProductType::Printed;
    }

    public static function canDetachPriceInquirySupplier(Admin $admin, PriceInquiryRequest $request): bool
    {
        return self::canAttachPriceInquirySupplier($admin, $request);
    }

    public static function canSavePriceInquiryQuote(Admin $admin, PriceInquiryRequest $request, Supplier $supplier): bool
    {
        if (! self::hasAny($admin)) {
            return false;
        }

        if ($supplier->assigned_admin_id !== $admin->id) {
            return false;
        }

        $isPrinted = $request->product?->product_type === ProductType::Printed;

        if (self::isPrintedOnly($admin) && ! $isPrinted) {
            return false;
        }

        return self::isOfficer($admin) || self::isPrintedOfficer($admin);
    }

    public static function canActOnPriceInquiry(Admin $admin, PriceInquiryRequest $request): bool
    {
        if (! self::hasAny($admin)) {
            return true;
        }

        $isPrinted = $request->product?->product_type === ProductType::Printed;

        if (self::isPrintedOnly($admin) && ! $isPrinted) {
            return false;
        }

        if (! (self::isOfficer($admin) || self::isPrintedOfficer($admin))) {
            return false;
        }

        return $request->quotes()
            ->whereHas('supplier', fn (Builder $supplier) => $supplier
                ->where('suppliers.assigned_admin_id', $admin->id))
            ->exists();
    }
}

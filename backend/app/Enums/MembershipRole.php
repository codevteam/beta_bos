<?php

namespace App\Enums;

enum MembershipRole: string
{
    case TenantOwner = 'tenant_owner';
    case StoreManager = 'store_manager';
    case OrderOperator = 'order_operator';
    case ContentEditor = 'content_editor';
    case Customer = 'customer';

    /**
     * Roles that grant access to store-admin endpoints.
     */
    public function isStaff(): bool
    {
        return $this !== self::Customer;
    }
}

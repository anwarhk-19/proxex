<?php

namespace App\Enums;

enum UserRole: string
{
    case MasterAdmin = 'master_admin';
    case ShopOwner = 'shop_owner';
    case ShopEmployee = 'shop_employee';
}

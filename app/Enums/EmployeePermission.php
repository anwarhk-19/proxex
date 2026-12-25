<?php

namespace App\Enums;

/**
 * Extra abilities a shop owner may grant an employee. Viewing and printing
 * orders comes with being an active employee.
 *
 * Never add a permission for downloading or deleting customer documents, or
 * for changing retention: no shop user may hold one, the owner included.
 */
enum EmployeePermission: string
{
    case UpdateOrderStatus = 'orders.update_status';
    case RecordPayments = 'payments.record';
    case ManagePrinters = 'printers.manage';
    case ManagePricing = 'pricing.manage';
    case ManageQrCodes = 'qr_codes.manage';
    case ManageEmployees = 'employees.manage';
    case ViewReports = 'reports.view';

    public function label(): string
    {
        return match ($this) {
            self::UpdateOrderStatus => 'Update order status',
            self::RecordPayments => 'Record payments and refunds',
            self::ManagePrinters => 'Manage printers',
            self::ManagePricing => 'Change prices',
            self::ManageQrCodes => 'Manage QR codes',
            self::ManageEmployees => 'Manage employees',
            self::ViewReports => 'View reports',
        };
    }
}

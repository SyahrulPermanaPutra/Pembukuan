<?php

namespace App\Enums;

/**
 * Tanggung jawab karyawan pada outlet tertentu (tabel employee_outlet_roles).
 */
enum OutletRole: string
{
    /** Boleh mencatat pemakaian, barang masuk, transfer, dan opname stok outlet. */
    case StockKeeper = 'stock_keeper';
}

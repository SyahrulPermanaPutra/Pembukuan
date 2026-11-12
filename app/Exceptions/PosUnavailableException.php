<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Total transaksi tidak bisa diambil dari POS (XenPOS mati, login gagal, outlet belum dipetakan,
 * atau shift POS tidak ditemukan). Pesannya aman ditampilkan ke admin/karyawan.
 */
class PosUnavailableException extends RuntimeException {}

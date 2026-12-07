<?php

namespace App\Features\Reporting\Services;

use App\Features\Inventory\Enums\AdjustmentReason;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Reporting\Exports\CsvStreamWriter;
use App\Features\Reporting\Exports\XlsxStreamWriter;
use App\Features\Reporting\Helpers\DecimalQuantity;
use App\Features\Reporting\Queries\InventoryMovementIntelligenceQuery;
use App\Features\Reporting\Repositories\Contracts\ReportingRepositoryInterface;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    public function __construct(
        private readonly ReportingRepositoryInterface $repository
    ) {}

    public function exportBalances(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'id';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorBalances($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'SKU', 'Nama Produk', 'Kategori', 'Satuan',
            'Kode Lokasi', 'Nama Lokasi', 'Kondisi', 'Saldo', 'Stok Minimum',
            'Status Produk', 'Status Lokasi',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                yield [
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->category_name ?? '',
                    $item->unit_name ?? '',
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    ($item->condition ?? 'GOOD') === 'DEFECTIVE' ? 'RUSAK (DEFECTIVE)' : 'BAGUS (GOOD)',
                    DecimalQuantity::formatForExport($item->quantity),
                    DecimalQuantity::formatForExport($item->minimum_stock ?? 0),
                    ($item->is_product_active ?? true) ? 'Aktif' : 'Nonaktif',
                    ($item->is_frozen ?? false) ? 'Dibekukan' : 'Normal',
                ];
            }
        };

        return $this->downloadStream('inventory-balances', $headers, $generator(), $format);
    }

    public function exportLowStock(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'shortage_quantity';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorLowStock($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'SKU', 'Nama Produk', 'Kategori', 'Satuan',
            'Kode Lokasi', 'Nama Lokasi', 'Saldo Tersedia', 'Stok Minimum',
            'Kekurangan', 'Status Produk',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                yield [
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->category_name ?? '',
                    $item->unit_name ?? '',
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    DecimalQuantity::formatForExport($item->on_hand_quantity),
                    DecimalQuantity::formatForExport($item->minimum_stock),
                    DecimalQuantity::formatForExport($item->shortage_quantity),
                    $item->is_product_active ? 'Aktif' : 'Nonaktif',
                ];
            }
        };

        return $this->downloadStream('low-stock', $headers, $generator(), $format);
    }

    public function exportStockCard(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $productId = (int) $filters['product_id'];
        $locationId = (int) $filters['location_id'];

        $startDate = $filters['start_date'] ?? CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->toDateString();
        $endDate = $filters['end_date'] ?? CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $startDateTime = CarbonImmutable::parse($startDate, 'Asia/Jakarta')->startOfDay()->format('Y-m-d H:i:s');
        $endNextDayDateTime = CarbonImmutable::parse($endDate, 'Asia/Jakarta')->startOfDay()->addDay()->format('Y-m-d H:i:s');

        $cursor = $this->repository->getCursorStockCardMovements(
            $allowedLocationIds,
            $productId,
            $locationId,
            $startDateTime,
            $endNextDayDateTime
        );

        $headers = [
            'Tanggal Dokumen', 'Waktu Posting', 'Jenis Movement', 'Nomor Referensi',
            'SKU', 'Nama Produk', 'Kode Lokasi', 'Nama Lokasi',
            'Dari / Ke (Transfer)', 'Quantity Sebelum', 'Quantity Masuk', 'Quantity Keluar', 'Quantity Sesudah',
            'Pengguna', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $m) {
                $quantityBefore = DecimalQuantity::normalize((string) $m->quantity_before);
                $quantityAfter = DecimalQuantity::normalize((string) $m->quantity_after);

                $delta = bcsub($quantityAfter, $quantityBefore, 4);

                if (bccomp($delta, '0.0000', 4) > 0) {
                    $quantityIn = $delta;
                    $quantityOut = '0.0000';
                } elseif (bccomp($delta, '0.0000', 4) < 0) {
                    $quantityIn = '0.0000';
                    $quantityOut = bcsub('0.0000', $delta, 4);
                } else {
                    $quantityIn = '0.0000';
                    $quantityOut = '0.0000';
                }

                $postedAt = $m->created_at ? CarbonImmutable::parse($m->created_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';
                $refNumber = ! empty($m->reference_number) ? $m->reference_number : ($m->movement_id ?? '');

                $movementTypeLabel = MovementType::tryFrom((string) $m->movement_type)?->label() ?? (string) $m->movement_type;

                if ($m->movement_type === MovementType::TRANSFER_IN->value) {
                    $counterpart = ! empty($m->transfer_origin_name)
                        ? 'Dari: '.($m->transfer_origin_code ? $m->transfer_origin_code.' - ' : '').$m->transfer_origin_name
                        : '';
                } elseif ($m->movement_type === MovementType::TRANSFER_OUT->value) {
                    $counterpart = ! empty($m->transfer_destination_name)
                        ? 'Ke: '.($m->transfer_destination_code ? $m->transfer_destination_code.' - ' : '').$m->transfer_destination_name
                        : '';
                } elseif (! empty($m->store_name)) {
                    $counterpart = 'Toko: '.($m->store_code ? $m->store_code.' - ' : '').$m->store_name;
                } else {
                    $counterpart = '';
                }

                yield [
                    $m->occurred_at ? CarbonImmutable::parse($m->occurred_at, 'Asia/Jakarta')->format('Y-m-d') : '-',
                    $postedAt,
                    $movementTypeLabel,
                    $refNumber,
                    $m->sku ?? '',
                    $m->product_name ?? '',
                    $m->location_code ?? '',
                    $m->location_name ?? '',
                    $counterpart,
                    DecimalQuantity::formatForExport($quantityBefore),
                    DecimalQuantity::formatForExport($quantityIn),
                    DecimalQuantity::formatForExport($quantityOut),
                    DecimalQuantity::formatForExport($quantityAfter),
                    $m->creator_name ?? ($m->creator_username ?? '-'),
                    $m->notes ?? '',
                ];
            }
        };

        return $this->downloadStream('stock-card', $headers, $generator(), $format);
    }

    public function exportStockReceipts(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'posted_at';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorStockReceiptReport($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'Nomor Penerimaan', 'Tanggal Dokumen', 'Waktu Posting', 'Supplier',
            'Kode Lokasi', 'Nama Lokasi', 'SKU', 'Nama Produk', 'Satuan',
            'Quantity', 'Harga Satuan', 'Total Nilai (Rp)', 'Dibuat Oleh', 'Diposting Oleh', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                $postedAt = $item->movement_posted_at
                    ? CarbonImmutable::parse($item->movement_posted_at, 'Asia/Jakarta')->format('Y-m-d H:i:s')
                    : '-';
                $docDate = $item->receipt_date
                    ? CarbonImmutable::parse($item->receipt_date, 'Asia/Jakarta')->format('Y-m-d')
                    : '-';
                [$unitPrice, $totalAmount] = $this->computeValuation($item->quantity, $item->unit_price ?? null);

                yield [
                    $item->receipt_number ?? '',
                    $docDate,
                    $postedAt,
                    $item->supplier_name ?? '',
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->unit_name ?? '',
                    DecimalQuantity::formatForExport($item->quantity),
                    $unitPrice,
                    $totalAmount,
                    $item->creator_name ?? ($item->creator_username ?? '-'),
                    $item->poster_name ?? ($item->poster_username ?? '-'),
                    $item->notes ?? '',
                ];
            }
        };

        return $this->downloadStream('stock-receipts', $headers, $generator(), $format);
    }

    public function exportStockIssues(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'posted_at';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorStockIssueReport($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'Nomor Pengeluaran', 'Tanggal Dokumen', 'Waktu Posting',
            'Kode Lokasi', 'Nama Lokasi', 'Tujuan', 'SKU', 'Nama Produk', 'Satuan',
            'Quantity', 'Harga Satuan', 'Total Nilai (Rp)', 'Dibuat Oleh', 'Diposting Oleh', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                $postedAt = $item->movement_posted_at
                    ? CarbonImmutable::parse($item->movement_posted_at, 'Asia/Jakarta')->format('Y-m-d H:i:s')
                    : '-';
                $docDate = $item->issue_date
                    ? CarbonImmutable::parse($item->issue_date, 'Asia/Jakarta')->format('Y-m-d')
                    : '-';
                [$unitPrice, $totalAmount] = $this->computeValuation($item->quantity, $item->unit_price ?? null);

                yield [
                    $item->issue_number ?? '',
                    $docDate,
                    $postedAt,
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    $item->purpose ?? '',
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->unit_name ?? '',
                    DecimalQuantity::formatForExport($item->quantity),
                    $unitPrice,
                    $totalAmount,
                    $item->creator_name ?? ($item->creator_username ?? '-'),
                    $item->poster_name ?? ($item->poster_username ?? '-'),
                    $item->notes ?? '',
                ];
            }
        };

        return $this->downloadStream('stock-issues', $headers, $generator(), $format);
    }

    public function exportStockTransfers(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $dateBasis = strtoupper($filters['date_basis'] ?? 'SENT_AT');
        $sortField = $filters['sort_by'] ?? ($dateBasis === 'RECEIVED_AT' ? 'received_at' : 'sent_at');
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorStockTransferReport($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'Nomor Transfer', 'Tanggal Dokumen', 'Status', 'Lokasi Asal', 'Lokasi Tujuan',
            'SKU', 'Nama Produk', 'Satuan', 'Quantity',
            'Dikirim Oleh', 'Waktu Dikirim', 'Diterima Oleh', 'Waktu Diterima',
            'Status Dalam Perjalanan', 'Durasi Transit Detik',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                $sentAt = $item->sent_at ? CarbonImmutable::parse($item->sent_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';
                $receivedAt = $item->received_at ? CarbonImmutable::parse($item->received_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';
                $docDate = $item->transfer_date ? CarbonImmutable::parse($item->transfer_date, 'Asia/Jakarta')->format('Y-m-d') : '-';

                $isInTransit = ($item->status === 'IN_TRANSIT');
                $transitSeconds = null;
                if ($item->sent_at) {
                    $start = CarbonImmutable::parse($item->sent_at);
                    $end = $item->received_at ? CarbonImmutable::parse($item->received_at) : CarbonImmutable::now();
                    $transitSeconds = max(0, $start->diffInSeconds($end));
                }

                yield [
                    $item->transfer_number ?? '',
                    $docDate,
                    $item->status ?? '',
                    $item->origin_location_name ?? '',
                    $item->destination_location_name ?? '',
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->unit_name ?? '',
                    DecimalQuantity::formatForExport($item->quantity),
                    $item->sender_name ?? ($item->sender_username ?? '-'),
                    $sentAt,
                    $item->receiver_name ?? ($item->receiver_username ?? '-'),
                    $receivedAt,
                    $isInTransit ? 'Ya' : 'Tidak',
                    $transitSeconds !== null ? (string) $transitSeconds : '-',
                ];
            }
        };

        return $this->downloadStream('stock-transfers', $headers, $generator(), $format);
    }

    public function exportStockAdjustments(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'posted_at';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorStockAdjustmentReport($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'Nomor Adjustment', 'Tanggal Dokumen', 'Waktu Posting', 'Direction', 'Reason Code',
            'Alasan', 'Kode Lokasi', 'Nama Lokasi', 'SKU', 'Nama Produk', 'Satuan',
            'Quantity', 'Harga Satuan', 'Total Nilai (Rp)', 'Diposting Oleh', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                $postedAt = $item->posted_at ? CarbonImmutable::parse($item->posted_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';
                $docDate = $item->adjustment_date ? CarbonImmutable::parse($item->adjustment_date, 'Asia/Jakarta')->format('Y-m-d') : '-';

                $reasonCode = $item->reason_code ?? '';
                $reasonLabel = $reasonCode;
                try {
                    $reasonEnum = AdjustmentReason::tryFrom($reasonCode);
                    if ($reasonEnum) {
                        $reasonLabel = $reasonEnum->label();
                    }
                } catch (\Throwable) {
                }

                [$unitPrice, $totalAmount] = $this->computeValuation($item->quantity, $item->unit_price ?? null);

                yield [
                    $item->adjustment_number ?? '',
                    $docDate,
                    $postedAt,
                    $item->direction ?? '',
                    $reasonCode,
                    $reasonLabel,
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->unit_name ?? '',
                    DecimalQuantity::formatForExport($item->quantity),
                    $unitPrice,
                    $totalAmount,
                    $item->poster_name ?? ($item->poster_username ?? '-'),
                    $item->notes ?? '',
                ];
            }
        };

        return $this->downloadStream('stock-adjustments', $headers, $generator(), $format);
    }

    public function exportStockOpnames(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $sortField = $filters['sort_by'] ?? 'posted_at';
        $sortDirection = $filters['sort_order'] ?? 'desc';

        $cursor = $this->repository->getCursorStockOpnameReport($allowedLocationIds, $filters, $sortField, $sortDirection);

        $headers = [
            'Nomor Opname', 'Tanggal Dokumen', 'Waktu Posting', 'Kode Lokasi', 'Nama Lokasi',
            'SKU', 'Nama Produk', 'Satuan', 'Snapshot Quantity', 'Counted Quantity',
            'Signed Variance', 'Movement Direction', 'Produk Tidak Terduga',
            'Dihitung Oleh', 'Diposting Oleh', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                $postedAt = $item->posted_at ? CarbonImmutable::parse($item->posted_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';
                $docDate = $item->opname_date ? CarbonImmutable::parse($item->opname_date, 'Asia/Jakarta')->format('Y-m-d') : '-';

                $variance = DecimalQuantity::formatForExport($item->variance_quantity);
                $comp = bccomp(DecimalQuantity::normalize($item->variance_quantity ?? '0'), '0.0000', 4);
                $signedVariance = ($comp > 0 ? '+' : '').$variance;

                $movementDirection = '-';
                if ($comp > 0) {
                    $movementDirection = 'Selisih Masuk';
                } elseif ($comp < 0) {
                    $movementDirection = 'Selisih Keluar';
                }

                yield [
                    $item->opname_number ?? '',
                    $docDate,
                    $postedAt,
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    $item->sku ?? '',
                    $item->product_name ?? '',
                    $item->unit_name ?? '',
                    DecimalQuantity::formatForExport($item->snapshot_quantity),
                    DecimalQuantity::formatForExport($item->counted_quantity),
                    $signedVariance,
                    $movementDirection,
                    $item->is_unexpected ? 'Ya' : 'Tidak',
                    $item->counter_name ?? ($item->counter_username ?? '-'),
                    $item->poster_name ?? ($item->poster_username ?? '-'),
                    $item->item_notes ?? ($item->opname_notes ?? ''),
                ];
            }
        };

        return $this->downloadStream('stock-opnames', $headers, $generator(), $format);
    }

    public function exportInventoryMovement(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $type = ($filters['type'] ?? 'slow-moving') === 'fast-moving' ? 'fast-moving' : 'slow-moving';
        $periodDays = isset($filters['period']) && in_array((int) $filters['period'], InventoryMovementIntelligenceQuery::ALLOWED_PERIODS, true)
            ? (int) $filters['period']
            : InventoryMovementIntelligenceQuery::DEFAULT_PERIOD;

        $locationId = ! empty($filters['location_id']) ? (int) $filters['location_id'] : null;

        if ($locationId !== null && ! in_array($locationId, $allowedLocationIds, true)) {
            abort(403, 'Akses ke lokasi ini ditolak.');
        }

        $targetLocationIds = $locationId !== null ? [$locationId] : $allowedLocationIds;
        $periodInfo = InventoryMovementIntelligenceQuery::calculatePeriodDates($periodDays);

        if ($type === 'fast-moving') {
            $query = InventoryMovementIntelligenceQuery::buildFastMovingBaseQuery($targetLocationIds, $periodInfo, $filters);
            $query->select([
                'products.sku',
                'products.barcode',
                'products.name as product_name',
                'categories.name as category_name',
                'units.symbol as unit_symbol',
                'units.code as unit_code',
                'locations.code as location_code',
                'locations.name as location_name',
                'inventory_balances.quantity as raw_current_stock',
                'oa.total_outbound_quantity',
                'oa.outbound_movement_count',
                'oa.movement_days',
                'oa.last_outbound_at',
            ])->orderBy('oa.total_outbound_quantity', 'desc')->orderBy('products.id', 'asc');

            $headers = [
                'SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan',
                'Kode Lokasi', 'Nama Lokasi', 'Stok Saat Ini', 'Total Kuantitas Keluar',
                'Jumlah Transaksi Keluar', 'Hari Aktif Bergerak', 'Rata-rata Keluar Harian',
                'Velocity Score', 'Pengeluaran Terakhir',
            ];

            $cursor = $query->cursor();
            $generator = function () use ($cursor, $periodDays) {
                foreach ($cursor as $item) {
                    $totalOutbound = DecimalQuantity::normalize((string) $item->total_outbound_quantity);
                    $avgDaily = bcdiv($totalOutbound, (string) $periodDays, 4);
                    $lastOutbound = $item->last_outbound_at ? CarbonImmutable::parse($item->last_outbound_at, 'Asia/Jakarta')->format('Y-m-d H:i:s') : '-';

                    yield [
                        $item->sku ?? '',
                        $item->barcode ?? '',
                        $item->product_name ?? '',
                        $item->category_name ?? '',
                        $item->unit_symbol ?: ($item->unit_code ?: ''),
                        $item->location_code ?? '',
                        $item->location_name ?? '',
                        DecimalQuantity::formatForExport((string) ($item->raw_current_stock ?? '0')),
                        DecimalQuantity::formatForExport($totalOutbound),
                        (string) ($item->outbound_movement_count ?? 0),
                        (string) ($item->movement_days ?? 0),
                        DecimalQuantity::formatForExport($avgDaily),
                        DecimalQuantity::formatForExport($avgDaily),
                        $lastOutbound,
                    ];
                }
            };

            return $this->downloadStream("fast-moving-{$periodDays}d", $headers, $generator(), $format);
        }

        $query = InventoryMovementIntelligenceQuery::buildSlowMovingBaseQuery($targetLocationIds, $periodInfo, $filters);
        $query->select([
            'products.sku',
            'products.barcode',
            'products.name as product_name',
            'categories.name as category_name',
            'units.symbol as unit_symbol',
            'units.code as unit_code',
            'locations.code as location_code',
            'locations.name as location_name',
            'inventory_balances.quantity as raw_current_stock',
            'lm.last_movement_at',
        ])->orderByRaw('(lm.last_movement_at IS NULL) DESC, lm.last_movement_at ASC')->orderBy('products.name', 'asc');

        $headers = [
            'SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Satuan',
            'Kode Lokasi', 'Nama Lokasi', 'Stok Saat Ini', 'Pergerakan Terakhir',
            'Hari Tidak Bergerak', 'Jumlah Mutasi',
        ];

        $cursor = $query->cursor();
        $today = $periodInfo['today'];

        $generator = function () use ($cursor, $today) {
            foreach ($cursor as $item) {
                $lastMovementAt = $item->last_movement_at !== null ? CarbonImmutable::parse($item->last_movement_at, 'Asia/Jakarta') : null;
                $daysSince = $lastMovementAt !== null
                    ? (string) abs((int) $today->startOfDay()->diffInDays($lastMovementAt->startOfDay(), false))
                    : 'Tidak pernah';
                $lastFormatted = $lastMovementAt ? $lastMovementAt->format('Y-m-d H:i:s') : 'Belum pernah';

                yield [
                    $item->sku ?? '',
                    $item->barcode ?? '',
                    $item->product_name ?? '',
                    $item->category_name ?? '',
                    $item->unit_symbol ?: ($item->unit_code ?: ''),
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    DecimalQuantity::formatForExport((string) ($item->raw_current_stock ?? '0')),
                    $lastFormatted,
                    $daysSince,
                    '0',
                ];
            }
        };

        return $this->downloadStream("slow-moving-{$periodDays}d", $headers, $generator(), $format);
    }

    public function exportStoreAllocations(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $cursor = $this->repository->getCursorStoreAllocationReport($allowedLocationIds, $filters);

        $headers = [
            'Nomor Alokasi', 'Tanggal Alokasi', 'Nama Toko', 'Kode Toko', 'Alamat Toko',
            'Teknisi', 'Lokasi Teknisi', 'Produk Dipasang', 'SKU Dipasang', 'Harga Satuan', 'Qty Pasang', 'Total Nilai (Rp)', 'S/N Baru',
            'Produk Ditarik', 'SKU Ditarik', 'Qty Ditarik', 'S/N Ditarik', 'Alasan Kerusakan', 'Catatan',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                yield [
                    $item->allocation_number ?? '',
                    $item->allocated_at ?? '',
                    $item->store_name ?? '',
                    $item->store_code ?? '',
                    $item->store_address ?? '',
                    $item->technician_name ?? '',
                    $item->technician_location_name ?? '',
                    $item->product_name ?? '',
                    $item->product_sku ?? '',
                    isset($item->unit_price) ? (string) $item->unit_price : '0',
                    DecimalQuantity::formatForExport($item->quantity),
                    isset($item->total_value) ? (string) $item->total_value : '0',
                    $item->serial_number ?? '',
                    $item->pulled_product_name ?? '',
                    $item->pulled_product_sku ?? '',
                    $item->pulled_quantity !== null ? DecimalQuantity::formatForExport($item->pulled_quantity) : '',
                    $item->pulled_serial_number ?? '',
                    $item->defective_reason ?? '',
                    $item->notes ?? '',
                ];
            }
        };

        return $this->downloadStream('laporan-alokasi-toko', $headers, $generator(), $format);
    }

    public function exportFieldBalances(array $allowedLocationIds, array $filters, string $format = 'csv'): StreamedResponse
    {
        $cursor = $this->repository->getCursorFieldBalances($allowedLocationIds, $filters);

        $headers = [
            'Teknisi', 'Kode Lokasi', 'Nama Lokasi',
            'SKU', 'Nama Produk', 'Kategori', 'Satuan',
            'Harga Satuan',
            'Siap Pasang (GOOD)', 'Rusak Lapangan (DEFECTIVE)', 'Total Saldo Lapangan',
            'Total Nilai (Rp)',
        ];

        $generator = function () use ($cursor) {
            foreach ($cursor as $item) {
                yield [
                    $item->technician_name ?? '',
                    $item->location_code ?? '',
                    $item->location_name ?? '',
                    $item->product_sku ?? '',
                    $item->product_name ?? '',
                    $item->category_name ?? '',
                    $item->unit_name ?? '',
                    (float) ($item->unit_price ?? 0),
                    DecimalQuantity::formatForExport($item->good_quantity),
                    DecimalQuantity::formatForExport($item->defective_quantity),
                    DecimalQuantity::formatForExport($item->total_quantity),
                    (float) ($item->total_value ?? ((float) ($item->total_quantity ?? 0) * (float) ($item->unit_price ?? 0))),
                ];
            }
        };

        return $this->downloadStream('laporan-saldo-teknisi-lapangan', $headers, $generator(), $format);
    }

    /**
     * Compute numeric unit price and 2-decimal total rupiah valuation for export rows.
     *
     * @return array{0: float, 1: float}
     */
    private function computeValuation(mixed $quantity, mixed $unitPrice): array
    {
        $numericUnitPrice = $unitPrice !== null ? (float) $unitPrice : 0.0;
        $qtyString = DecimalQuantity::normalize($quantity !== null ? (string) $quantity : '0');
        $priceString = $unitPrice !== null && is_numeric($unitPrice) && ! str_contains(strtolower((string) $unitPrice), 'e')
            ? (string) $unitPrice
            : sprintf('%.4F', $numericUnitPrice);
        $totalAmount = (float) bcmul($qtyString, $priceString, 2);

        return [$numericUnitPrice, $totalAmount];
    }

    private function downloadStream(string $slug, array $headers, iterable $rows, string $format = 'csv'): StreamedResponse
    {
        $format = strtolower($format) === 'xlsx' ? 'xlsx' : 'csv';
        $timestamp = CarbonImmutable::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "{$slug}-{$timestamp}.{$format}";

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($headers, $rows) {
                XlsxStreamWriter::writeStream('php://output', $headers, $rows);
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            CsvStreamWriter::writeStream($handle, $headers, $rows);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

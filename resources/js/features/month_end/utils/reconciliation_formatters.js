import { formatQuantity, formatRupiah } from '@/shared/utils/formatters';

export const RECONCILIATION_STATUS_TABS = [
  { value: 'ALL', label: 'Semua Aktif' },
  { value: 'DISCREPANCY', label: 'Semua Selisih' },
  { value: 'QTY_DIFF', label: 'Selisih Qty' },
  { value: 'PRICE_DIFF_ONLY', label: 'Beda Harga Saja' },
  { value: 'ONLY_IN_PDF', label: 'Hanya di PDF' },
  { value: 'ONLY_IN_STOCKEDP', label: 'Hanya di StockEdp' },
  { value: 'MATCH', label: 'Match' },
];

export function reconciliationStatusLabel(rec) {
  if (rec?.is_stale || rec?.status === 'STALE') return 'Perlu Rekonsil Ulang';
  if (rec?.status === 'MATCHED') return 'Match';
  return 'Ada Selisih';
}

export function reconciliationStatusBadgeClass(rec) {
  if (rec?.is_stale || rec?.status === 'STALE') return 'bg-gray-200 text-gray-700';
  if (rec?.status === 'MATCHED') return 'bg-emerald-100 text-emerald-700';
  return 'bg-amber-100 text-amber-800';
}

export function itemStatusLabel(status) {
  switch (status) {
    case 'MATCH':
      return 'Match';
    case 'PRICE_DIFF_ONLY':
      return 'Beda Harga';
    case 'QTY_DIFF':
      return 'Selisih Qty';
    case 'ONLY_IN_PDF':
      return 'Hanya di PDF';
    case 'ONLY_IN_STOCKEDP':
      return 'Hanya di StockEdp';
    default:
      return status || '-';
  }
}

export function itemBadgeClass(status) {
  switch (status) {
    case 'MATCH':
      return 'bg-emerald-100 text-emerald-700';
    case 'PRICE_DIFF_ONLY':
      return 'bg-amber-100 text-amber-800';
    case 'QTY_DIFF':
      return 'bg-rose-100 text-rose-700';
    case 'ONLY_IN_PDF':
      return 'bg-orange-100 text-orange-800';
    case 'ONLY_IN_STOCKEDP':
      return 'bg-purple-100 text-purple-800';
    default:
      return 'bg-gray-100 text-gray-700';
  }
}

export function isRowPriceSyncable(row, { isStale = false } = {}) {
  if (isStale) return false;

  return Boolean(
    row?.product_id &&
    Number(row.pdf_unit_price || 0) > 0 &&
    Math.abs(Number(row.pdf_unit_price || 0) - Number(row.sys_unit_price || 0)) >= 0.01
  );
}

export function formatSignedQty(val) {
  const num = Number(val || 0);
  if (Math.abs(num) < 0.0001) return '0';
  return num > 0 ? `+${formatQuantity(num)}` : formatQuantity(num);
}

export function formatSignedRupiah(val) {
  const num = Number(val || 0);
  if (Math.abs(num) < 0.01) return 'Rp 0';
  return num > 0 ? `+${formatRupiah(num)}` : `-${formatRupiah(Math.abs(num))}`;
}

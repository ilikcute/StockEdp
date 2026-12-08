export function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * Bangun dokumen HTML aman untuk cetak Berita Acara PDF dari seluruh baris snapshot terfilter.
 */
export function buildBeritaAcaraHtml({
  period,
  summary,
  rows,
  filterLabels = [],
  formatRupiah,
  formatQuantity,
  formatTimestamp,
}) {
  const closedByName =
    typeof period?.closed_by === 'object'
      ? period.closed_by?.name
      : period?.closed_by;

  // Kelompokkan item per kategori dan hitung rekap kategori dari data terfilter yang dicetak
  const groups = {};
  for (const item of rows) {
    const cName = item.product?.category?.name || 'Tanpa Kategori';
    if (!groups[cName]) {
      groups[cName] = {
        items: [],
        productIds: new Set(),
        totalClosingQty: 0,
        totalValuation: 0,
        totalIn: 0,
        totalOut: 0,
      };
    }
    groups[cName].items.push(item);
    if (item.product_id) {
      groups[cName].productIds.add(item.product_id);
    }
    groups[cName].totalClosingQty += Number(item.closing_balance || 0);
    groups[cName].totalValuation += Number(item.total_value || 0);
    groups[cName].totalIn += Number(item.total_in || 0);
    groups[cName].totalOut += Number(item.total_out || 0);
  }

  const categoryEntries = Object.entries(groups).sort(([a], [b]) => a.localeCompare(b));

  const catBreakdownRows = categoryEntries
    .map(
      ([catName, group], idx) => `
      <tr>
        <td style="border:1px solid #cbd5e1;padding:5px 8px;text-align:center;">${idx + 1}</td>
        <td style="border:1px solid #cbd5e1;padding:5px 8px;font-weight:600;color:#0f172a;">${escapeHtml(catName)}</td>
        <td style="border:1px solid #cbd5e1;padding:5px 8px;text-align:center;">${group.productIds.size || group.items.length} SKU</td>
        <td style="border:1px solid #cbd5e1;padding:5px 8px;text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(group.totalClosingQty))} unit</td>
        <td style="border:1px solid #cbd5e1;padding:5px 8px;text-align:right;font-weight:bold;color:#047857;">${escapeHtml(formatRupiah(group.totalValuation))}</td>
      </tr>
    `
    )
    .join('');

  let itemCounter = 0;
  let rowsHtml = '';

  for (const [catName, group] of categoryEntries) {
    const safeCatName = escapeHtml(catName);

    rowsHtml += `
      <tr style="background-color:#e2e8f0;font-weight:bold;">
        <td colspan="10" style="border:1px solid #94a3b8;padding:6px 8px;font-size:11px;color:#0f172a;text-transform:uppercase;">
          KATEGORI: ${safeCatName} (${group.items.length} Baris)
        </td>
      </tr>
    `;

    group.items.forEach((r) => {
      itemCounter += 1;
      rowsHtml += `
        <tr>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:center;">${itemCounter}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;">
            <strong>${escapeHtml(r.product?.name || '-')}</strong><br/>
            <small style="color:#64748b;">SKU: ${escapeHtml(r.product?.sku || '-')}</small>
          </td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;">${escapeHtml(r.location?.name || '-')}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:center;">${r.condition === 'GOOD' ? 'BAIK' : 'RUSAK'}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(r.opening_balance))}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;color:#059669;font-family:monospace;">+${escapeHtml(formatQuantity(r.total_in))}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;color:#e11d48;font-family:monospace;">-${escapeHtml(formatQuantity(r.total_out))}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-weight:bold;font-family:monospace;">${escapeHtml(formatQuantity(r.closing_balance))}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;">${escapeHtml(formatRupiah(r.unit_price))}</td>
          <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-weight:bold;color:#047857;">${escapeHtml(formatRupiah(r.total_value))}</td>
        </tr>
      `;
    });

    rowsHtml += `
      <tr style="background-color:#f1f5f9;font-weight:bold;border-bottom:2px solid #94a3b8;">
        <td colspan="4" style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;color:#334155;">
          Subtotal Kategori ${safeCatName}:
        </td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;">-</td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;color:#059669;font-family:monospace;">+${escapeHtml(formatQuantity(group.totalIn))}</td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;color:#e11d48;font-family:monospace;">-${escapeHtml(formatQuantity(group.totalOut))}</td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;font-family:monospace;color:#0f172a;">${escapeHtml(formatQuantity(group.totalClosingQty))}</td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;">-</td>
        <td style="border:1px solid #cbd5e1;padding:5px 6px;text-align:right;color:#047857;">${escapeHtml(formatRupiah(group.totalValuation))}</td>
      </tr>
    `;
  }

  const filterBannerHtml =
    filterLabels.length > 0
      ? `<div style="background:#eef2ff;border:1px solid #c7d2fe;color:#312e81;padding:6px 10px;border-radius:6px;margin-bottom:12px;font-size:10.5px;">
          <strong>Filter Aktif:</strong> ${escapeHtml(filterLabels.join(' • '))}
        </div>`
      : '';

  return `
    <!DOCTYPE html>
    <html>
      <head>
        <title>Berita Acara Tutup Buku - ${escapeHtml(period?.month_name)}</title>
        <style>
          body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 11px; color: #111; margin: 20px; }
          .header { text-align: center; border-bottom: 2px solid #1e293b; padding-bottom: 10px; margin-bottom: 15px; }
          .title { font-size: 15px; font-weight: bold; text-transform: uppercase; margin: 0; }
          .subtitle { font-size: 11px; color: #475569; margin-top: 4px; }
          .meta-grid { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 11px; }
          table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 10.5px; }
          th { background: #f1f5f9; border: 1px solid #94a3b8; padding: 6px; }
          .summary-box { display: flex; justify-content: space-between; background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px; margin-bottom: 15px; border-radius: 6px; }
          .section-title { font-size: 12px; font-weight: bold; margin: 15px 0 6px 0; color: #1e293b; text-transform: uppercase; }
          .signature-grid { display: flex; justify-content: space-around; margin-top: 40px; text-align: center; }
          .sig-line { margin-top: 55px; border-top: 1px solid #333; width: 180px; }
        </style>
      </head>
      <body>
        <div class="header">
          <div class="title">BERITA ACARA TUTUP BUKU BULANAN PERSEDIAAN</div>
          <div class="subtitle">Sistem Manajemen Persediaan EDP (StockEdp)</div>
        </div>

        <div class="meta-grid">
          <div>
            <div><strong>Periode Pembukuan:</strong> ${escapeHtml(period?.month_name)} (${escapeHtml(period?.period_key)})</div>
            <div><strong>Tanggal Cut-Off:</strong> ${escapeHtml(period?.end_date)}</div>
          </div>
          <div style="text-align:right;">
            <div><strong>Petugas Penutup:</strong> ${escapeHtml(closedByName || 'Supervisor / Admin')}</div>
            <div><strong>Waktu Penutupan:</strong> ${escapeHtml(formatTimestamp(period?.closed_at))}</div>
          </div>
        </div>

        ${filterBannerHtml}

        <div class="summary-box">
          <div><strong>Total Baris/SKU:</strong> ${escapeHtml(summary?.total_items ?? rows.length)} Baris</div>
          <div><strong>Total Kuantitas Fisik:</strong> ${escapeHtml(formatQuantity(summary?.total_closing_qty))} Unit</div>
          <div><strong>Total Nilai Persediaan:</strong> ${escapeHtml(formatRupiah(summary?.total_valuation))}</div>
        </div>

        ${catBreakdownRows ? `
          <div class="section-title">Rekapitulasi Nilai Persediaan per Kategori Produk</div>
          <table>
            <thead>
              <tr>
                <th style="width:30px;">No</th>
                <th style="text-align:left;">Kategori Produk</th>
                <th style="width:100px;">Jumlah SKU</th>
                <th style="text-align:right;width:130px;">Total Saldo Fisik</th>
                <th style="text-align:right;width:150px;">Total Nilai Valuasi</th>
              </tr>
            </thead>
            <tbody>
              ${catBreakdownRows}
            </tbody>
          </table>
        ` : ''}

        <div class="section-title">Rincian Fisik & Valuasi per Item Barang (Dikelompokkan per Kategori)</div>
        <table>
          <thead>
            <tr>
              <th>No</th>
              <th>Produk & SKU</th>
              <th>Lokasi</th>
              <th>Kondisi</th>
              <th>Awal</th>
              <th>Masuk</th>
              <th>Keluar</th>
              <th>Saldo Akhir</th>
              <th>Harga Satuan</th>
              <th>Total Nilai</th>
            </tr>
          </thead>
          <tbody>
            ${rowsHtml}
          </tbody>
        </table>

        <div class="signature-grid">
          <div>
            <div>Dibuat Oleh,</div>
            <div class="sig-line"></div>
            <div>Petugas Gudang / EDP</div>
          </div>
          <div>
            <div>Diketahui & Disetujui Oleh,</div>
            <div class="sig-line"></div>
            <div>Supervisor Persediaan / Admin</div>
          </div>
        </div>

        <script>
          window.onload = function() {
            window.print();
          };
        ${'<'}/script>
      </body>
    </html>
  `;
}

/**
 * Bangun dokumen HTML cetak (Print-to-PDF) untuk LPP Sementara s/d Tanggal Cut-Off (kondisi GOOD lintas lokasi).
 */
export function buildProvisionalLppHtml({
  meta,
  summary,
  rows,
  formatRupiah,
  formatQuantity,
}) {
  const sourceLabel = meta?.opening_source === 'CLOSED_PREVIOUS_MONTH'
    ? `Snapshot CLOSED (${meta?.opening_period_key || '-'})`
    : 'Rollback Saldo Live Saat Ini';

  const rowsHtml = rows.map((r, idx) => `
    <tr>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:center;">${idx + 1}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;font-family:monospace;">${escapeHtml(r.sku)}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;">${escapeHtml(r.name)}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:center;">${escapeHtml(r.unit_label || '-')}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(r.opening_qty))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;color:#059669;font-family:monospace;">+${escapeHtml(formatQuantity(r.in_qty))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;color:#e11d48;font-family:monospace;">-${escapeHtml(formatQuantity(r.out_qty))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(r.adjustment_qty))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-weight:bold;font-family:monospace;">${escapeHtml(formatQuantity(r.closing_qty))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;">${escapeHtml(formatRupiah(r.unit_price))}</td>
      <td style="border:1px solid #cbd5e1;padding:4px 6px;text-align:right;font-weight:bold;color:#047857;">${escapeHtml(formatRupiah(r.closing_rp))}</td>
    </tr>
  `).join('');

  return `
    <!DOCTYPE html>
    <html>
      <head>
        <title>LPP Sementara ${escapeHtml(meta?.start_date)} s/d ${escapeHtml(meta?.cutoff_date)}</title>
        <style>
          body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 11px; color: #111; margin: 20px; }
          .header { text-align: center; border-bottom: 2px solid #1e293b; padding-bottom: 10px; margin-bottom: 14px; }
          .title { font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 0; }
          .subtitle { font-size: 11px; color: #475569; margin-top: 4px; }
          .meta-grid { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 11px; }
          .summary-box { display: flex; justify-content: space-between; background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px; margin-bottom: 14px; border-radius: 6px; }
          table { width: 100%; border-collapse: collapse; font-size: 10px; }
          th { background: #f1f5f9; border: 1px solid #94a3b8; padding: 5px 6px; }
          tfoot td { background: #eef2ff; border: 1px solid #94a3b8; padding: 6px; font-weight: bold; }
        </style>
      </head>
      <body>
        <div class="header">
          <div class="title">LAPORAN POSISI PERSEDIAAN (LPP SEMENTARA S/D TANGGAL CUT-OFF)</div>
          <div class="subtitle">Kondisi BAIK (GOOD) Agregasi Seluruh Lokasi &bull; StockEdp</div>
        </div>
        <div class="meta-grid">
          <div>
            <div><strong>Rentang Tanggal:</strong> ${escapeHtml(meta?.start_date)} s/d ${escapeHtml(meta?.cutoff_date)}</div>
            <div><strong>Kategori Filter:</strong> ${escapeHtml(meta?.category_name || 'Semua Kategori')}</div>
          </div>
          <div style="text-align:right;">
            <div><strong>Sumber Saldo Awal:</strong> ${escapeHtml(sourceLabel)}</div>
            <div><strong>Jumlah SKU Aktif:</strong> ${escapeHtml(summary?.total_skus ?? rows.length)} SKU</div>
          </div>
        </div>
        <div class="summary-box">
          <div><strong>Awal:</strong> ${escapeHtml(formatQuantity(summary?.qty?.opening || 0))}</div>
          <div><strong>Masuk:</strong> +${escapeHtml(formatQuantity(summary?.qty?.in || 0))}</div>
          <div><strong>Keluar:</strong> -${escapeHtml(formatQuantity(summary?.qty?.out || 0))}</div>
          <div><strong>Adjust:</strong> ${escapeHtml(formatQuantity(summary?.qty?.adjustment || summary?.qty?.adj || 0))}</div>
          <div><strong>Saldo Akhir:</strong> ${escapeHtml(formatQuantity(summary?.qty?.closing || 0))} (${escapeHtml(formatRupiah(summary?.rp?.closing || 0))})</div>
        </div>
        <table>
          <thead>
            <tr>
              <th>No</th>
              <th>SKU</th>
              <th>Nama Produk</th>
              <th>Sat</th>
              <th>Awal</th>
              <th>Masuk</th>
              <th>Keluar</th>
              <th>Adjust</th>
              <th>Akhir s/d Tgl</th>
              <th>Harga Satuan</th>
              <th>Nilai Akhir</th>
            </tr>
          </thead>
          <tbody>${rowsHtml}</tbody>
          <tfoot>
            <tr>
              <td colspan="4" style="text-align:right;">TOTAL KESELURUHAN (${escapeHtml(summary?.total_skus ?? rows.length)} SKU):</td>
              <td style="text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(summary?.qty?.opening || 0))}</td>
              <td style="text-align:right;font-family:monospace;">+${escapeHtml(formatQuantity(summary?.qty?.in || 0))}</td>
              <td style="text-align:right;font-family:monospace;">-${escapeHtml(formatQuantity(summary?.qty?.out || 0))}</td>
              <td style="text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(summary?.qty?.adjustment || summary?.qty?.adj || 0))}</td>
              <td style="text-align:right;font-family:monospace;">${escapeHtml(formatQuantity(summary?.qty?.closing || 0))}</td>
              <td></td>
              <td style="text-align:right;color:#047857;">${escapeHtml(formatRupiah(summary?.rp?.closing || 0))}</td>
            </tr>
          </tfoot>
        </table>
        <script>
          window.onload = function() {
            window.print();
          };
        ${'<'}/script>
      </body>
    </html>
  `;
}

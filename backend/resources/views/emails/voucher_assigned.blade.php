<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Voucher Baru Untuk Anda - Gamezygo</title>
  <style>
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      background-color: #0d0e15;
      color: #e2e8f0;
      margin: 0;
      padding: 24px;
    }
    .container {
      max-width: 600px;
      margin: 0 auto;
      background-color: #161826;
      border: 1px solid #282b3f;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
    }
    .header {
      background: linear-gradient(135deg, #6366f1 0%, #ec4899 100%);
      padding: 28px 24px;
      text-align: center;
    }
    .header h1 {
      color: #ffffff;
      margin: 0;
      font-size: 24px;
      letter-spacing: 0.5px;
    }
    .header p {
      color: #fce7f3;
      margin: 6px 0 0;
      font-size: 14px;
    }
    .content {
      padding: 24px;
    }
    .voucher-card {
      background: linear-gradient(135deg, #1e1b4b 0%, #311042 100%);
      border: 2px dashed #818cf8;
      border-radius: 12px;
      padding: 24px;
      text-align: center;
      margin: 20px 0;
    }
    .voucher-code {
      font-size: 28px;
      font-weight: 800;
      color: #38bdf8;
      letter-spacing: 2px;
      background: #0f172a;
      padding: 10px 20px;
      border-radius: 8px;
      display: inline-block;
      margin: 12px 0;
      border: 1px solid #334155;
    }
    .discount-badge {
      font-size: 18px;
      font-weight: 700;
      color: #f43f5e;
      margin-bottom: 8px;
    }
    .info-table {
      width: 100%;
      border-collapse: collapse;
      margin: 16px 0;
    }
    .info-table td {
      padding: 8px 0;
      font-size: 14px;
      color: #94a3b8;
    }
    .info-table td.value {
      text-align: right;
      color: #f1f5f9;
      font-weight: 600;
    }
    .btn-action {
      display: inline-block;
      background: linear-gradient(135deg, #6366f1 0%, #a855f7 100%);
      color: #ffffff !important;
      text-decoration: none;
      padding: 12px 28px;
      border-radius: 8px;
      font-weight: 700;
      font-size: 15px;
      margin-top: 16px;
    }
    .footer {
      background-color: #0d0e15;
      padding: 16px 24px;
      text-align: center;
      font-size: 12px;
      color: #64748b;
      border-top: 1px solid #1e2133;
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <h1>Selamat! Voucher Baru Tersedia 🎉</h1>
      <p>Halo, {{ $user->name ?? 'Gamer Gamezygo' }}!</p>
    </div>

    <div class="content">
      <p style="font-size: 15px; line-height: 1.6; margin-top: 0;">
        Anda baru saja mendapatkan voucher diskon eksklusif di Gamezygo: <strong>{{ $voucher->name }}</strong>. Gunakan kode ini saat melakukan checkout untuk mendapatkan potongan harga spesial!
      </p>

      <div class="voucher-card">
        <div class="discount-badge">
          @if($voucher->discount_type === 'percentage')
            POTONGAN {{ $voucher->discount_amount }}%
          @else
            POTONGAN Rp {{ number_format((float) $voucher->discount_amount, 0, ',', '.') }}
          @endif
        </div>
        <div>Gunakan kode voucher:</div>
        <div class="voucher-code">{{ $voucher->code }}</div>
        <div style="font-size: 13px; color: #cbd5e1;">Salin kode di atas saat checkout pesanan game Anda.</div>
      </div>

      <table class="info-table">
        <tr>
          <td>Minimal Pembelian</td>
          <td class="value">
            @if($voucher->min_purchase > 0)
              Rp {{ number_format((float) $voucher->min_purchase, 0, ',', '.') }}
            @else
              Tanpa Minimal
            @endif
          </td>
        </tr>
        @if($voucher->discount_type === 'percentage' && $voucher->max_discount > 0)
        <tr>
          <td>Maksimal Diskon</td>
          <td class="value">Rp {{ number_format((float) $voucher->max_discount, 0, ',', '.') }}</td>
        </tr>
        @endif
        <tr>
          <td>Berlaku Hingga</td>
          <td class="value">
            @if($voucher->expired_at)
              {{ \Carbon\Carbon::parse($voucher->expired_at)->format('d M Y, H:i') }} WIB
            @else
              Selama Kuota Tersedia
            @endif
          </td>
        </tr>
      </table>

      <div style="text-align: center; margin-top: 24px;">
        <a href="{{ config('app.url') }}" class="btn-action">Belanja Game Sekarang</a>
      </div>
    </div>

    <div class="footer">
      <p>&copy; {{ date('Y') }} Gamezygo. Seluruh hak cipta dilindungi.</p>
      <p>Email ini dikirim secara otomatis oleh sistem notifikasi Gamezygo.</p>
    </div>
  </div>
</body>
</html>

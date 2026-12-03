<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Pembaruan Game Request - Gamezygo</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #111;">Pembaruan Permintaan Game Anda</h2>

    <p>Halo,</p>

    @if(strtolower($status) === 'accepted')
        <p>Kabar baik! Permintaan game Anda untuk <strong>{{ $gameRequest->product_name ?? 'Game' }}</strong> telah <strong>disetujui</strong> oleh tim Gamezygo dan akan segera diproses untuk hadir di katalog kami.</p>
    @else
        <p>Terima kasih telah mengajukan permintaan untuk <strong>{{ $gameRequest->product_name ?? 'Game' }}</strong>. Saat ini permintaan tersebut <strong>belum dapat kami setujui</strong>.</p>
    @endif

    @if(!empty($gameRequest->admin_note))
        <p><strong>Catatan Admin:</strong> {{ $gameRequest->admin_note }}</p>
    @endif

    <p>Terima kasih telah menjadi bagian dari komunitas Gamezygo!</p>
</body>
</html>

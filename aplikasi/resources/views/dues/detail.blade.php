@extends($isAdmin?'layouts.papan-warga':'complaints.resident-layout')
@section('title','Detail iuran')
@section('content')
<div class="notice help-warning"><strong>Simulasi uang fiktif.</strong> Tidak ada pembayaran nyata atau rekening terhubung. Gunakan bukti fiktif saja.</div>
<div class="sectionhead"><p class="eyebrow">Rumah {{ $house->code }} · {{ $bill->period }}</p><h1>{{ $bill->kind }}</h1><a class="button secondary" href="{{ route($isAdmin?'dues.admin':'dues.resident') }}">Kembali ke tagihan</a></div>
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel dues-totals"><div><small>Tagihan</small><h2>Rp{{ number_format($bill->amount,0,',','.') }}</h2></div><div><small>Terverifikasi</small><h2>Rp{{ number_format($bill->paid_amount,0,',','.') }}</h2></div><div><small>Sisa</small><h2>Rp{{ number_format($bill->amount-$bill->paid_amount,0,',','.') }}</h2></div></section>
@if($bill->paid_amount<$bill->amount)<section class="panel help-form"><h2>{{ $isAdmin?'Catat pembayaran contoh':'Ajukan catatan pembayaran contoh' }}</h2>
<form method="post" action="{{ route($isAdmin?'dues.admin-submit':'dues.resident-submit',$bill->id) }}">@csrf<input type="hidden" name="submission_key" value="{{ $key }}">
<label for="amount">Nominal (Rp)</label><input id="amount" type="number" inputmode="numeric" name="amount" min="1" max="{{ $bill->amount-$bill->paid_amount }}" value="{{ is_scalar(old('amount'))?old('amount'):'' }}" required>
<label for="method">Cara pembayaran</label><select id="method" name="method">@foreach($methods as $id=>$label)<option value="{{ $id }}" @selected(old('method')===$id)>{{ $label }}</option>@endforeach</select>
<label for="payment_date">Tanggal pembayaran contoh</label><input type="date" id="payment_date" name="payment_date" max="{{ now('Asia/Jakarta')->toDateString() }}" value="{{ is_string(old('payment_date'))?old('payment_date'):now('Asia/Jakarta')->toDateString() }}" required>
<label for="reference">Referensi fiktif (wajib untuk transfer)</label><input id="reference" name="reference" maxlength="100" value="{{ is_string(old('reference'))?old('reference'):'' }}"><p class="hint">Jangan memasukkan nomor rekening atau dokumen asli.</p>
<button type="submit">Simpan menunggu verifikasi</button></form></section>@endif
<section class="panel help-history"><h2>{{ $isAdmin?'Daftar pembayaran':'Catatan pembayaran yang saya ajukan' }}</h2><p class="muted">{{ $isAdmin?'Periksa pembayaran dan konfirmasi sebelum menyetujui.':'Catatan pribadi warga lain tidak ditampilkan, meskipun serumah.' }}</p>
<ul class="announcement-list">@forelse($payments as $payment)<li class="announcement-row"><div class="announcement-top"><span class="badge {{ $payment->status==='verified'?'':'off' }}">{{ $statuses[$payment->status] }}</span><small>{{ $payment->payment_date }} · {{ $methods[$payment->method] }}</small></div><h3>Rp{{ number_format($payment->amount,0,',','.') }}</h3>@if($payment->reference)<p>Referensi: {{ $payment->reference }}</p>@endif
@if($payment->reject_reason)<p class="notice error">Ditolak: {{ $payment->reject_reason }}</p>@endif
@if($payment->reverse_reason)<p class="notice error">Dikoreksi: {{ $payment->reverse_reason }}</p>@endif
@if($payment->receipt_id)
<p><a class="edit-link" href="{{ route($isAdmin?'dues.admin-receipt':'dues.resident-receipt',[$bill->id,$payment->id]) }}">Unduh bukti pembayaran</a></p><p class="hint">Berkas privat. Bukti bukan konfirmasi uang diterima.</p>
@elseif($payment->status === 'pending' && (int)$payment->submitted_by === (int)auth()->id())
<form method="post" enctype="multipart/form-data" action="{{ route($isAdmin?'dues.admin-receipt.upload':'dues.resident-receipt.upload',[$bill->id,$payment->id]) }}">@csrf
<label for="receipt-{{ $payment->id }}">Lampirkan bukti fiktif (opsional)</label>
<input id="receipt-{{ $payment->id }}" type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf" required>
<p class="hint">JPG, PNG atau PDF maksimal 5 MB. Setelah disimpan tidak bisa ditimpa. Jangan unggah data rekening atau identitas asli.</p>
<button type="submit" class="secondary">Simpan bukti privat</button></form>
@else
<p class="hint">Belum ada bukti pembayaran.</p>
@endif
@if($isAdmin&&$payment->status==='pending')
<form method="post" action="{{ route('dues.verify',[$bill->id,$payment->id]) }}">@csrf<label class="check-row"><input type="checkbox" name="received_confirmed" value="1" required> Konfirmasi penerimaan pembayaran contoh dan nominal sesuai.</label><button type="submit">Verifikasi pembayaran</button></form>
<form method="post" action="{{ route('dues.reject',[$bill->id,$payment->id]) }}">@csrf<label for="reason-{{ $payment->id }}">Alasan penolakan</label><input id="reason-{{ $payment->id }}" name="reject_reason" maxlength="500" required><button type="submit" class="secondary">Tolak</button></form>
@endif</li>@empty<li class="empty">Belum ada catatan pembayaran.</li>@endforelse</ul>
<nav class="pages" aria-label="Halaman pembayaran">@if($payments->previousPageUrl())<a href="{{ $payments->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $payments->currentPage() }} dari {{ $payments->lastPage() }}</span>@if($payments->nextPageUrl())<a href="{{ $payments->nextPageUrl() }}">Berikutnya</a>@endif</nav></section>
@endsection

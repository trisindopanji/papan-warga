<?php

namespace App\Http\Controllers;

use App\Support\CashGovernance;
use App\Support\ReceiptFile;
use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DuesController extends Controller
{
    public const METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer'];

    public const STATUS = ['pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak', 'reversed' => 'Dikoreksi'];

    private function simulation(): void
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function admin(Request $request): int
    {
        $this->simulation();
        abort_unless(StaffAccess::allows($request->user(), 'finance'), 403);

        return (int) $request->user()->community_id;
    }

    private function residentHouse(Request $request): ?int
    {
        $this->simulation();
        $user = $request->user();
        abort_unless($user?->role === 'warga' && $user->resident_status === 'approved' && (int) $user->community_id === 1 &&
            $request->session()->get('resident_access_version') === (int) $user->resident_access_version, 403);
        $id = DB::table('resident_family_links as l')->join('families as f', 'f.id', '=', 'l.family_id')
            ->join('houses as h', 'h.id', '=', 'f.house_id')->leftJoin('family_members as m', function ($join) {
                $join->on('m.id', '=', 'l.member_id')->on('m.family_id', '=', 'f.id');
            })->where('l.user_id', $user->id)->where('f.community_id', 1)->where('h.community_id', 1)
            ->where('f.status', 'aktif')->where('h.status', 'aktif')
            ->where(function ($q) {
                $q->whereNull('l.member_id')->orWhere('m.status', 'aktif');
            })
            ->value('h.id');

        return $id ? (int) $id : null;
    }

    private function bills(int $cid)
    {
        return DB::table('dues_bills')->where('community_id', $cid);
    }

    private function bill(int $cid, int $id, ?int $house = null): object
    {
        $query = $this->bills($cid)->where('id', $id);
        if ($house !== null) {
            $query->where('house_id', $house);
        }

        return $query->first() ?? abort(404);
    }

    public function adminIndex(Request $request)
    {
        $cid = $this->admin($request);
        $bills = DB::table('dues_bills')->join('houses', 'houses.id', '=', 'dues_bills.house_id')->where('dues_bills.community_id', $cid)
            ->where('houses.community_id', $cid)->select('dues_bills.*', 'houses.code as house_code')
            ->orderByDesc('dues_bills.period')->orderBy('houses.code')->paginate(25);

        return view('dues.admin', [
            'bills' => $bills, 'houses' => DB::table('houses')->where('community_id', $cid)->where('status', 'aktif')->orderBy('code')->get(['id', 'code']),
            'received' => (int) $this->bills($cid)->sum('paid_amount'),
        ]);
    }

    public function storeBill(Request $request)
    {
        $cid = $this->admin($request);
        $data = $request->validate([
            'house_id' => ['bail', 'required', 'integer', Rule::exists('houses', 'id')->where('community_id', $cid)->where('status', 'aktif')],
            'period' => ['bail', 'required', 'date_format:Y-m'],
            'kind' => ['bail', 'required', 'string', 'max:64'],
            'amount' => ['bail', 'required', 'integer', 'min:1', 'max:1000000000'],
        ]);
        $data['kind'] = Str::lower(trim($data['kind']));
        try {
            $id = DB::table('dues_bills')->insertGetId($data + ['community_id' => $cid, 'paid_amount' => 0, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['kind' => 'Tagihan jenis ini sudah ada untuk rumah dan periode tersebut.']);
        }

        return redirect()->route('dues.admin-show', $id)->with('success', 'Tagihan contoh diterbitkan.');
    }

    public function residentIndex(Request $request)
    {
        $house = $this->residentHouse($request);
        $bills = $house ? $this->bills(1)->where('house_id', $house)->orderByDesc('period')->orderBy('id')->paginate(20) : null;

        return view('dues.resident', ['bills' => $bills]);
    }

    private function detail(Request $request, object $bill, bool $admin)
    {
        $query = DB::table('dues_payments')->where('community_id', $bill->community_id)->where('bill_id', $bill->id);
        if (! $admin) {
            $query->where('submitted_by', $request->user()->id);
        }

        $query->select('dues_payments.*')->addSelect(['receipt_id' => DB::table('dues_receipts')
            ->whereColumn('payment_id', 'dues_payments.id')->whereColumn('community_id', 'dues_payments.community_id')
            ->limit(1)->select('id')]);

        return view('dues.detail', [
            'bill' => $bill, 'house' => DB::table('houses')->where('community_id', $bill->community_id)->where('id', $bill->house_id)->first(),
            'payments' => $query->orderByDesc('id')->paginate(20), 'isAdmin' => $admin, 'methods' => self::METHODS, 'statuses' => self::STATUS, 'key' => (string) Str::uuid(),
        ]);
    }

    public function adminShow(Request $request, int $id)
    {
        return $this->detail($request, $this->bill($this->admin($request), $id), true);
    }

    public function residentShow(Request $request, int $id)
    {
        $house = $this->residentHouse($request);
        abort_unless($house, 404);

        return $this->detail($request, $this->bill(1, $id, $house), false);
    }

    public function adminSubmit(Request $request, int $id)
    {
        return $this->submit($request, $this->bill($this->admin($request), $id), true);
    }

    public function residentSubmit(Request $request, int $id)
    {
        $house = $this->residentHouse($request);
        abort_unless($house, 404);

        return $this->submit($request, $this->bill(1, $id, $house), false);
    }

    private function submit(Request $request, object $bill, bool $admin)
    {
        $data = $request->validate([
            'submission_key' => ['bail', 'required', 'uuid'],
            'amount' => ['bail', 'required', 'integer', 'min:1', 'max:1000000000'],
            'method' => ['bail', 'required', 'string', Rule::in(array_keys(self::METHODS))],
            'payment_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'reference' => ['bail', Rule::requiredIf($request->input('method') === 'transfer'), 'nullable', 'string', 'max:100'],
        ]);
        $data['reference'] = $data['method'] === 'transfer' ? trim($data['reference']) : null;
        $actor = (int) $request->user()->id;
        $route = $admin ? 'dues.admin-show' : 'dues.resident-show';
        $existing = DB::table('dues_payments')->where('bill_id', $bill->id)->where('submitted_by', $actor)->where('submission_key', $data['submission_key'])->exists();
        if ($existing) {
            return redirect()->route($route, $bill->id);
        }
        if ((int) $data['amount'] > (int) $bill->amount - (int) $bill->paid_amount) {
            throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan.']);
        }
        try {
            DB::transaction(function () use ($data, $bill, $actor) {
                DB::table('communities')->where('id', $bill->community_id)->lockForUpdate()->first();
                CashGovernance::assertOpen((int) $bill->community_id, $data['payment_date'], 'payment_date');
                DB::table('dues_payments')->insert($data + ['community_id' => $bill->community_id, 'bill_id' => $bill->id, 'submitted_by' => $actor, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! DB::table('dues_payments')->where('bill_id', $bill->id)->where('submitted_by', $actor)->where('submission_key', $data['submission_key'])->exists()) {
                throw $e;
            }
        }

        return redirect()->route($route, $bill->id)->with('success', 'Catatan pembayaran menunggu verifikasi. Belum menambah kas.');
    }

    public function verify(Request $request, int $id, int $payment)
    {
        $cid = $this->admin($request);
        $bill = $this->bill($cid, $id);
        $request->validate(['received_confirmed' => ['accepted']], ['received_confirmed.accepted' => 'Pastikan uang contoh telah diterima dan catatan sesuai sebelum verifikasi.']);
        $actor = (int) $request->user()->id;
        try {
            DB::transaction(function () use ($cid, $bill, $payment, $actor) {
                DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
                $p = DB::table('dues_payments')->where('community_id', $cid)->where('bill_id', $bill->id)->where('id', $payment)->lockForUpdate()->first() ?? abort(404);
                if ($p->status === 'verified') {
                    return;
                }
                if ($p->status !== 'pending') {
                    throw ValidationException::withMessages(['payment' => 'Pembayaran tidak berstatus menunggu verifikasi.']);
                }
                CashGovernance::assertOpen($cid, $p->payment_date, 'payment');
                $key = $p->method === 'transfer' ? hash('sha256', Str::lower(trim($p->reference))) : null;
                $changed = DB::table('dues_payments')->where('community_id', $cid)->where('bill_id', $bill->id)->where('id', $payment)->where('status', 'pending')->update([
                    'status' => 'verified', 'verified_transfer_key' => $key, 'reviewed_by' => $actor, 'reviewed_at' => now(), 'updated_at' => now(),
                ]);
                if (! $changed) {
                    throw ValidationException::withMessages(['payment' => 'Status pembayaran sudah berubah.']);
                }
                $paid = $this->bills($cid)->where('id', $bill->id)->whereRaw('paid_amount + ? <= amount', [$p->amount])->increment('paid_amount', $p->amount, ['updated_at' => now()]);
                if (! $paid) {
                    throw ValidationException::withMessages(['payment' => 'Pembayaran melebihi sisa tagihan; periksa dan tolak bila tidak sesuai.']);
                }
                DB::table('cash_entries')->insert(['community_id' => $cid, 'payment_id' => $payment, 'direction' => 'income', 'source' => 'dues', 'amount' => $p->amount, 'entry_date' => $p->payment_date, 'recorded_by' => $actor, 'created_at' => now()]);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['payment' => 'Referensi transfer sudah terverifikasi atau catatan kas sudah ada. Periksa duplikasi.']);
        }

        return redirect()->route('dues.admin-show', $id)->with('success', 'Pembayaran terverifikasi; kas masuk dicatat satu kali.');
    }

    public function reject(Request $request, int $id, int $payment)
    {
        $cid = $this->admin($request);
        $this->bill($cid, $id);
        $data = $request->validate(['reject_reason' => ['bail', 'required', 'string', 'max:500']]);
        $query = DB::table('dues_payments')->where('community_id', $cid)->where('bill_id', $id)->where('id', $payment);
        $p = (clone $query)->first() ?? abort(404);
        if ($p->status === 'rejected') {
            return redirect()->route('dues.admin-show', $id);
        }
        if (! $query->where('status', 'pending')->update($data + ['status' => 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'updated_at' => now()])) {
            throw ValidationException::withMessages(['payment' => 'Pembayaran terverifikasi tidak dapat ditolak.']);
        }

        return redirect()->route('dues.admin-show', $id)->with('success', 'Catatan pembayaran ditolak; kas tidak berubah.');
    }

    private function receiptPayment(Request $request, int $id, int $payment, bool $admin): object
    {
        if ($admin) {
            $cid = $this->admin($request);
            $this->bill($cid, $id);
        } else {
            $house = $this->residentHouse($request);
            abort_unless($house, 404);
            $cid = 1;
            $this->bill(1, $id, $house);
        }
        $query = DB::table('dues_payments')->where('community_id', $cid)->where('bill_id', $id)->where('id', $payment);
        if (! $admin) {
            $query->where('submitted_by', $request->user()->id);
        }

        return $query->first() ?? abort(404);
    }

    public function residentReceipt(Request $request, int $id, int $payment)
    {
        return $this->downloadReceipt($this->receiptPayment($request, $id, $payment, false));
    }

    public function adminReceipt(Request $request, int $id, int $payment)
    {
        return $this->downloadReceipt($this->receiptPayment($request, $id, $payment, true));
    }

    private function downloadReceipt(object $payment)
    {
        $receipt = DB::table('dues_receipts')->where('community_id', $payment->community_id)->where('payment_id', $payment->id)->first() ?? abort(404);

        return ReceiptFile::download($receipt);
    }

    public function residentReceiptUpload(Request $request, int $id, int $payment)
    {
        return $this->uploadReceipt($request, $this->receiptPayment($request, $id, $payment, false), false);
    }

    public function adminReceiptUpload(Request $request, int $id, int $payment)
    {
        return $this->uploadReceipt($request, $this->receiptPayment($request, $id, $payment, true), true);
    }

    private function uploadReceipt(Request $request, object $payment, bool $admin)
    {
        $actor = (int) $request->user()->id;
        abort_unless((int) $payment->submitted_by === $actor, 403);
        $route = $admin ? 'dues.admin-show' : 'dues.resident-show';
        if ($payment->status !== 'pending') {
            throw ValidationException::withMessages(['receipt' => 'Bukti hanya bisa ditambahkan saat pembayaran menunggu verifikasi.']);
        }
        if (DB::table('dues_receipts')->where('payment_id', $payment->id)->exists()) {
            return redirect()->route($route, $payment->bill_id)->with('success', 'Bukti sebelumnya tetap tersimpan. Tidak ada berkas yang ditimpa.');
        }
        $request->validate(['receipt' => ['bail', 'required', 'file', 'max:5120']]);
        $file = $request->file('receipt');
        $meta = ReceiptFile::validate($file);
        $key = bin2hex(random_bytes(32));
        $stored = false;
        try {
            $created = DB::transaction(function () use ($payment, $actor, $meta, $key, $file, &$stored) {
                $current = DB::table('dues_payments')->where('id', $payment->id)->where('community_id', $payment->community_id)
                    ->where('bill_id', $payment->bill_id)->where('submitted_by', $actor)->lockForUpdate()->first() ?? abort(404);
                if ($current->status !== 'pending') {
                    throw ValidationException::withMessages(['receipt' => 'Status pembayaran sudah berubah.']);
                }
                if (DB::table('dues_receipts')->where('payment_id', $payment->id)->exists()) {
                    return false;
                }
                $stored = true;
                ReceiptFile::save($file, $key);
                DB::table('dues_receipts')->insert($meta + [
                    'community_id' => $payment->community_id, 'payment_id' => $payment->id,
                    'uploaded_by' => $actor, 'storage_key' => $key, 'created_at' => now(),
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($stored && ! DB::table('dues_receipts')->where('storage_key', $key)->exists()) {
                Storage::disk('dues_receipts')->delete($key);
            }
            if (! DB::table('dues_receipts')->where('payment_id', $payment->id)->exists()) {
                throw $e;
            }
            $created = false;
        } catch (\Throwable $e) {
            if ($stored && ! DB::table('dues_receipts')->where('storage_key', $key)->exists()) {
                Storage::disk('dues_receipts')->delete($key);
            }
            throw $e;
        }

        return redirect()->route($route, $payment->bill_id)->with('success', $created ? 'Bukti tersimpan privat. Pembayaran tetap menunggu verifikasi.' : 'Bukti sebelumnya tetap tersimpan. Tidak ada berkas yang ditimpa.');
    }
}

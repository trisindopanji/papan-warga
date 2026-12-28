<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CashGovernanceController;
use App\Http\Controllers\CommunityLogoController;
use App\Http\Controllers\CommunityProfileController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DuesBatchController;
use App\Http\Controllers\DuesController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FamilyImportController;
use App\Http\Controllers\HelpPushController;
use App\Http\Controllers\HelpRequestController;
use App\Http\Controllers\HouseController;
use App\Http\Controllers\HouseImportController;
use App\Http\Controllers\InfoAttachmentController;
use App\Http\Controllers\ResidentController;
use App\Http\Controllers\ResidentFamilyController;
use App\Http\Controllers\ResidentRecoveryController;
use App\Http\Controllers\ResidentReviewController;
use App\Http\Controllers\StaffManageController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::get('/login', [AuthController::class, 'show'])->middleware('guest')->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest')->name('login.store');
Route::get('/dashboard', [AuthController::class, 'dashboard'])->middleware('auth')->name('dashboard');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::middleware('auth')->group(function () {
    Route::get('/rumah', [HouseController::class, 'index'])->name('houses.index');
    Route::post('/rumah', [HouseController::class, 'store'])->name('houses.store');
    Route::get('/rumah/{id}/edit', [HouseController::class, 'edit'])->whereNumber('id')->name('houses.edit');
    Route::put('/rumah/{id}', [HouseController::class, 'update'])->whereNumber('id')->name('houses.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/pengumuman', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/pengumuman/pratinjau', [AnnouncementController::class, 'preview'])->name('announcements.preview');
    Route::post('/pengumuman', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/pengumuman/{id}/edit', [AnnouncementController::class, 'edit'])->whereNumber('id')->name('announcements.edit');
    Route::put('/pengumuman/{id}', [AnnouncementController::class, 'update'])->whereNumber('id')->name('announcements.update');
    Route::post('/pengumuman/{id}/terbitkan', [AnnouncementController::class, 'publish'])->whereNumber('id')->name('announcements.publish');
    Route::post('/pengumuman/{id}/tarik', [AnnouncementController::class, 'withdraw'])->whereNumber('id')->name('announcements.withdraw');
});

Route::middleware('guest')->group(function () {
    Route::get('/daftar-warga', [ResidentController::class, 'registerForm'])->name('resident.register');
    Route::post('/daftar-warga', [ResidentController::class, 'register'])->middleware('throttle:5,1')->name('resident.register.store');
    Route::get('/masuk-warga', [ResidentController::class, 'loginForm'])->name('resident.login');
    Route::post('/masuk-warga', [ResidentController::class, 'login'])->middleware('throttle:20,1')->name('resident.login.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/warga', [ResidentController::class, 'home'])->name('resident.home');
    Route::get('/verifikasi-warga', [ResidentReviewController::class, 'index'])->name('residents.review');
    Route::post('/verifikasi-warga/{id}/setujui', [ResidentReviewController::class, 'approve'])->whereNumber('id')->name('residents.approve');
    Route::post('/verifikasi-warga/{id}/tolak', [ResidentReviewController::class, 'reject'])->whereNumber('id')->name('residents.reject');
    Route::post('/verifikasi-warga/{id}/nonaktifkan', [ResidentReviewController::class, 'disable'])->whereNumber('id')->name('residents.disable');
});

Route::middleware('auth')->group(function () {
    Route::get('/bantuan', [HelpRequestController::class, 'index'])->name('help.index');
    Route::get('/bantuan/pantau', [HelpRequestController::class, 'communityBoard'])->name('help.community');
    Route::get('/bantuan/pantau/ringkasan', [HelpRequestController::class, 'communityLive'])->name('help.community-live')->middleware('throttle:60,1');
    Route::get('/bantuan/pemberitahuan', [HelpRequestController::class, 'notification'])->name('help.notification');
    Route::get('/bantuan/ringkasan', [HelpRequestController::class, 'residentLive'])->name('help.resident-live')->middleware('throttle:60,1');
    Route::get('/bantuan/tiket-realtime', [HelpRequestController::class, 'streamTicket'])->name('help.stream-ticket')->middleware('throttle:30,1');
    Route::get('/bantuan/{id}/status', [HelpRequestController::class, 'caseLive'])->whereNumber('id')->name('help.case-live')->middleware('throttle:60,1');
    Route::get('/respons-bantuan/ringkasan', [HelpRequestController::class, 'adminLive'])->name('help.admin-live')->middleware('throttle:60,1');
    Route::post('/bantuan', [HelpRequestController::class, 'store'])->middleware('throttle:10,1')->name('help.store');
    Route::get('/bantuan/{id}', [HelpRequestController::class, 'show'])->whereNumber('id')->name('help.show');
    Route::post('/bantuan/{id}/batalkan', [HelpRequestController::class, 'cancel'])->whereNumber('id')->name('help.cancel');
    Route::get('/respons-bantuan', [HelpRequestController::class, 'queue'])->name('help.queue');
    Route::post('/respons-bantuan/{id}', [HelpRequestController::class, 'advance'])->whereNumber('id')->name('help.advance');
});

Route::middleware('auth')->group(function () {
    Route::get('/keluarga', [FamilyController::class, 'index'])->name('families.index');
    Route::post('/keluarga', [FamilyController::class, 'store'])->name('families.store');
    Route::get('/keluarga/{id}', [FamilyController::class, 'show'])->whereNumber('id')->name('families.show');
    Route::get('/keluarga/{id}/edit', [FamilyController::class, 'edit'])->whereNumber('id')->name('families.edit');
    Route::put('/keluarga/{id}', [FamilyController::class, 'update'])->whereNumber('id')->name('families.update');
    Route::post('/keluarga/{id}/anggota', [FamilyController::class, 'storeMember'])->whereNumber('id')->name('family-members.store');
    Route::get('/keluarga/{id}/anggota/{member}/edit', [FamilyController::class, 'editMember'])->whereNumber(['id', 'member'])->name('family-members.edit');
    Route::put('/keluarga/{id}/anggota/{member}', [FamilyController::class, 'updateMember'])->whereNumber(['id', 'member'])->name('family-members.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/verifikasi-warga/{id}/keluarga', [ResidentFamilyController::class, 'show'])->whereNumber('id')->name('residents.family');
    Route::post('/verifikasi-warga/{id}/keluarga', [ResidentFamilyController::class, 'assign'])->whereNumber('id')->name('residents.family.assign');
    Route::post('/verifikasi-warga/{id}/keluarga/putus', [ResidentFamilyController::class, 'unlink'])->whereNumber('id')->name('residents.family.unlink');
});

Route::middleware('auth')->group(function () {
    Route::get('/aduan', [ComplaintController::class, 'index'])->name('complaints.index');
    Route::post('/aduan', [ComplaintController::class, 'store'])->middleware('throttle:10,1')->name('complaints.store');
    Route::get('/aduan/{id}', [ComplaintController::class, 'show'])->whereNumber('id')->name('complaints.show');
    Route::post('/aduan/{id}', [ComplaintController::class, 'residentUpdate'])->whereNumber('id')->middleware('throttle:20,1')->name('complaints.resident-update');
    Route::get('/kelola-aduan', [ComplaintController::class, 'queue'])->name('complaints.queue');
    Route::get('/kelola-aduan/{id}', [ComplaintController::class, 'adminShow'])->whereNumber('id')->name('complaints.admin-show');
    Route::post('/kelola-aduan/{id}', [ComplaintController::class, 'adminUpdate'])->whereNumber('id')->middleware('throttle:30,1')->name('complaints.admin-update');
});

Route::middleware('auth')->group(function () {
    Route::get('/agenda', [AgendaController::class, 'residentIndex'])->name('agenda.resident');
    Route::get('/kelola-agenda', [AgendaController::class, 'index'])->name('agenda.admin');
    Route::post('/kelola-agenda', [AgendaController::class, 'store'])->name('agenda.store');
    Route::get('/kelola-agenda/{id}/edit', [AgendaController::class, 'edit'])->whereNumber('id')->name('agenda.edit');
    Route::put('/kelola-agenda/{id}', [AgendaController::class, 'update'])->whereNumber('id')->name('agenda.update');
    Route::post('/kelola-agenda/{id}/terbitkan', [AgendaController::class, 'publish'])->whereNumber('id')->name('agenda.publish');
    Route::post('/kelola-agenda/{id}/batal', [AgendaController::class, 'cancel'])->whereNumber('id')->name('agenda.cancel');
});

Route::middleware('auth')->group(function () {
    Route::get('/iuran', [DuesController::class, 'residentIndex'])->name('dues.resident');
    Route::get('/iuran/{id}', [DuesController::class, 'residentShow'])->whereNumber('id')->name('dues.resident-show');
    Route::post('/iuran/{id}', [DuesController::class, 'residentSubmit'])->whereNumber('id')->name('dues.resident-submit')->middleware('throttle:10,1');
    Route::get('/kelola-iuran', [DuesController::class, 'adminIndex'])->name('dues.admin');
    Route::post('/kelola-iuran', [DuesController::class, 'storeBill'])->name('dues.store');
    Route::get('/kelola-iuran/{id}', [DuesController::class, 'adminShow'])->whereNumber('id')->name('dues.admin-show');
    Route::post('/kelola-iuran/{id}', [DuesController::class, 'adminSubmit'])->whereNumber('id')->name('dues.admin-submit');
    Route::post('/kelola-iuran/{id}/pembayaran/{payment}/verifikasi', [DuesController::class, 'verify'])->whereNumber(['id', 'payment'])->name('dues.verify');
    Route::post('/kelola-iuran/{id}/pembayaran/{payment}/tolak', [DuesController::class, 'reject'])->whereNumber(['id', 'payment'])->name('dues.reject');
});

Route::middleware('auth')->group(function () {
    Route::get('/kas', [CashController::class, 'index'])->name('cash.index');
    Route::post('/kas', [CashController::class, 'store'])->name('cash.store');
    Route::get('/kas/ekspor', [CashController::class, 'export'])->name('cash.export');
    Route::post('/kas/{id}/koreksi', [CashController::class, 'reverse'])->whereNumber('id')->name('cash.reverse');
});

Route::middleware('auth')->group(function () {
    Route::get('/kelola-iuran/batch', [DuesBatchController::class, 'index'])->name('dues.batch');
    Route::post('/kelola-iuran/batch/pratinjau', [DuesBatchController::class, 'preview'])->name('dues.batch.preview');
    Route::post('/kelola-iuran/batch/terbitkan', [DuesBatchController::class, 'issue'])->name('dues.batch.issue');
});

Route::middleware('auth')->group(function () {
    Route::get('/verifikasi-warga/{id}/pemulihan', [ResidentRecoveryController::class, 'form'])->whereNumber('id')->name('residents.recovery');
    Route::post('/verifikasi-warga/{id}/pemulihan', [ResidentRecoveryController::class, 'issue'])->whereNumber('id')->middleware('throttle:5,1')->name('residents.recovery.issue');
});
Route::middleware('guest')->group(function () {
    Route::get('/pemulihan-warga', [ResidentRecoveryController::class, 'redeemForm'])->name('resident.recover');
    Route::post('/pemulihan-warga', [ResidentRecoveryController::class, 'redeem'])->middleware('throttle:8,1')->name('resident.recover.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/iuran/{id}/pembayaran/{payment}/bukti', [DuesController::class, 'residentReceipt'])->whereNumber(['id', 'payment'])->name('dues.resident-receipt');
    Route::post('/iuran/{id}/pembayaran/{payment}/bukti', [DuesController::class, 'residentReceiptUpload'])->whereNumber(['id', 'payment'])->middleware('throttle:10,1')->name('dues.resident-receipt.upload');
    Route::get('/kelola-iuran/{id}/pembayaran/{payment}/bukti', [DuesController::class, 'adminReceipt'])->whereNumber(['id', 'payment'])->name('dues.admin-receipt');
    Route::post('/kelola-iuran/{id}/pembayaran/{payment}/bukti', [DuesController::class, 'adminReceiptUpload'])->whereNumber(['id', 'payment'])->middleware('throttle:10,1')->name('dues.admin-receipt.upload');
});

Route::middleware('auth')->group(function () {
    Route::get('/pengaturan-rt', [CommunityProfileController::class, 'edit'])->name('community.profile');
    Route::put('/pengaturan-rt', [CommunityProfileController::class, 'update'])->name('community.profile.update');
    Route::get('/rumah/impor', [HouseImportController::class, 'index'])->name('houses.import');
    Route::get('/rumah/impor/template', [HouseImportController::class, 'template'])->name('houses.import.template');
    Route::post('/rumah/impor/pratinjau', [HouseImportController::class, 'preview'])->middleware('throttle:10,1')->name('houses.import.preview');
    Route::post('/rumah/impor/konfirmasi', [HouseImportController::class, 'commit'])->middleware('throttle:10,1')->name('houses.import.commit');
});
Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::post('/notifikasi-latihan', [HelpPushController::class, 'store'])->name('help.push.store');
    Route::delete('/notifikasi-latihan', [HelpPushController::class, 'destroy'])->name('help.push.destroy');
});
Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::get('/keluarga/impor', [FamilyImportController::class, 'index'])->name('families.import');
    Route::get('/keluarga/impor/template', [FamilyImportController::class, 'template'])->name('families.import.template');
    Route::post('/keluarga/impor/pratinjau', [FamilyImportController::class, 'preview'])->name('families.import.preview');
    Route::post('/keluarga/impor/konfirmasi', [FamilyImportController::class, 'commit'])->name('families.import.commit');
});
Route::middleware('auth')->group(function () {
    Route::get('/pengurus', [StaffManageController::class, 'index'])->name('staff.index');
    Route::post('/pengurus', [StaffManageController::class, 'create'])->middleware('throttle:8,1')->name('staff.create');
    Route::get('/pengurus/{id}', [StaffManageController::class, 'edit'])->whereNumber('id')->name('staff.edit');
    Route::post('/pengurus/{id}', [StaffManageController::class, 'change'])->whereNumber('id')->middleware('throttle:8,1')->name('staff.change');
});
Route::middleware('guest')->group(function () {
    Route::get('/pemulihan-pengurus', [StaffManageController::class, 'recoverForm'])->name('staff.recover');
    Route::post('/pemulihan-pengurus', [StaffManageController::class, 'redeem'])->middleware('throttle:8,1')->name('staff.recover.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/kelola-cctv', [CameraController::class, 'admin'])->name('cctv.admin');
    Route::post('/kelola-cctv', [CameraController::class, 'create'])->middleware('throttle:10,1')->name('cctv.create');
    Route::get('/kelola-cctv/{id}', [CameraController::class, 'manage'])->whereNumber('id')->name('cctv.manage');
    Route::post('/kelola-cctv/{id}/status', [CameraController::class, 'state'])->whereNumber('id')->middleware('throttle:10,1')->name('cctv.state');
    Route::post('/kelola-cctv/{id}/izin', [CameraController::class, 'grant'])->whereNumber('id')->middleware('throttle:10,1')->name('cctv.grant');
    Route::post('/kelola-cctv/{id}/izin/{grant}/cabut', [CameraController::class, 'revoke'])->whereNumber(['id', 'grant'])->middleware('throttle:10,1')->name('cctv.revoke');
    Route::get('/cctv', [CameraController::class, 'list'])->name('cctv.list');
    Route::get('/cctv/{id}', [CameraController::class, 'show'])->whereNumber('id')->name('cctv.show');
});
Route::view('/tentang-gratis', 'free-policy')->name('free.policy');
Route::middleware('auth')->group(function () {
    Route::get('/pembaruan', [UpdateController::class, 'index'])->name('updates.index');
    Route::post('/pembaruan/periksa', [UpdateController::class, 'check'])->middleware('throttle:5,1')->name('updates.check');
});
Route::middleware('auth')->group(function () {
    Route::get('/kas/persetujuan', [CashGovernanceController::class, 'index'])->name('cash.governance');
    Route::post('/kas/persetujuan/aktifkan', [CashGovernanceController::class, 'enable'])->name('cash.governance.enable');
    Route::post('/kas/persetujuan/{id}', [CashGovernanceController::class, 'decide'])->whereNumber('id')->name('cash.governance.decide');
    Route::post('/kas/tutup-periode', [CashGovernanceController::class, 'close'])->name('cash.governance.close');
    Route::post('/kas/laporan/{id}/terbitkan', [CashGovernanceController::class, 'publish'])->whereNumber('id')->name('cash.governance.publish');
    Route::get('/ringkasan-kas', [CashGovernanceController::class, 'resident'])->name('cash.resident-report');
});
Route::middleware('auth')->group(function () {
    Route::get('/lampiran-info/{kind}/{id}', [InfoAttachmentController::class, 'index'])->where(['kind' => 'pengumuman|agenda', 'id' => '[0-9]+'])->name('info.files');
    Route::post('/lampiran-info/{kind}/{id}', [InfoAttachmentController::class, 'upload'])->where(['kind' => 'pengumuman|agenda', 'id' => '[0-9]+'])->middleware('throttle:10,1')->name('info.upload');
    Route::post('/lampiran-info/{kind}/{id}/cabut', [InfoAttachmentController::class, 'revoke'])->where(['kind' => 'pengumuman|agenda', 'id' => '[0-9]+'])->name('info.revoke');
    Route::get('/unduh-lampiran-info/{attachment}', [InfoAttachmentController::class, 'download'])->whereNumber('attachment')->name('info.download');
});
Route::middleware('auth')->group(function () {
    Route::get('/logo-lingkungan', [CommunityLogoController::class, 'show'])->name('community.logo');
    Route::post('/pengaturan-rt/logo', [CommunityLogoController::class, 'update'])->middleware('throttle:5,1')->name('community.logo.update');
});

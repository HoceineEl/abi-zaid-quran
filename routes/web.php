<?php

use App\Models\Memorizer;
use App\Models\Student;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use App\Models\ReminderLog;
use App\Http\Controllers\AbsenceReportPrintController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\RegistrationImportFailuresController;

Route::view('/', 'welcome');

// Route::redirect('/quran-program', '/quran-program')->name('quran-program');
// Route::redirect('/association', '/association')->name('association');

Route::middleware('auth')->group(function () {

    Route::get('/whatsapp/{number}/{message}/{student_id}', function ($number, $message, $student_id) {
        $message = urlencode($message);
        $student = Student::with('progresses')->find($student_id);
        if ($student->progresses->where('date', now()->format('Y-m-d'))->count() == 0) {
            $student->progresses()->create([
                'created_by' => auth()->id(),
                'date' => now()->format('Y-m-d'),
                'page_id' => null,
                'lines_from' => null,
                'lines_to' => null,
                'status' => null,
            ]);
        }
        return view('redirects.whatsapp', ['number' => $number, 'message' => $message]);
    })->name('whatsapp');

    Route::get('/send-reminder/{number}/{message}/{memorizer_id}', function ($number, $message, $memorizer_id) {
        $message = urldecode($message);
        $memorizer = Memorizer::with('reminderLogs')->find($memorizer_id);
        // Create reminder log
        $memorizer->reminderLogs()->create([
            'type' => 'payment',
            'phone_number' => $number,
            'message' => '',
            'is_parent' => true,
        ]);

        $message = urlencode($message);
        return view('redirects.whatsapp', ['number' => $number, 'message' => $message]);
    })->name('memorizer-whatsapp');



    Route::get('/send-absence-whatsapp/{memorizer_id}', function ($memorizer_id) {
        $memorizer = Memorizer::findOrFail($memorizer_id);
        $phone = preg_replace('/[^0-9]/', '', $memorizer->phone ?? $memorizer->guardian?->phone ?? '');
        $message = $memorizer->getMessageToSend('absence');

        $memorizer->reminderLogs()->create([
            'type' => 'absence',
            'phone_number' => $phone,
            'message' => mb_substr($message, 0, 50),
            'is_parent' => true,
        ]);

        return view('redirects.whatsapp', ['number' => $phone, 'message' => rawurlencode($message)]);
    })->name('memorizer-absence-whatsapp');

    Route::get('/send-trouble-whatsapp/{number}/{message}/{memorizer_id}', function ($number, $message, $memorizer_id) {
        $message = urldecode($message);
        $memorizer = Memorizer::find($memorizer_id);
        // Create reminder log
        $memorizer->reminderLogs()->create([
            'type' => 'trouble',
            'phone_number' => $number,
            'message' => Str::of($message)->limit(50),
            'is_parent' => true,
        ]);

        $message = urlencode($message);
        return view('redirects.whatsapp', ['number' => $number, 'message' => $message]);
    })->name('memorizer-trouble-whatsapp');
    Route::get('/send-no_memorization-whatsapp/{number}/{message}/{memorizer_id}', function ($number, $message, $memorizer_id) {
        $message = urldecode($message);
        $memorizer = Memorizer::find($memorizer_id);
        // Create reminder log
        $memorizer->reminderLogs()->create([
            'type' => 'no_memorization',
            'phone_number' => $number,
            'message' => Str::of($message)->limit(50),
            'is_parent' => true,
        ]);

        $message = urlencode($message);
        return view('redirects.whatsapp', ['number' => $number, 'message' => $message]);
    })->name('memorizer-no_memorization-whatsapp');
    Route::get('/send-late-whatsapp/{number}/{message}/{memorizer_id}', function ($number, $message, $memorizer_id) {
        $message = urldecode($message);
        $memorizer = Memorizer::find($memorizer_id);
        // Create reminder log
        $memorizer->reminderLogs()->create([
            'type' => 'late',
            'phone_number' => $number,
            'message' => Str::of($message)->limit(50),
            'is_parent' => true,
        ]);

        $message = urlencode($message);
        return view('redirects.whatsapp', ['number' => $number, 'message' => $message]);
    })->name('memorizer-late-whatsapp');

    Route::get('payments/receipt', [PaymentReceiptController::class, 'show'])->name('payments.receipt');
    Route::get('reports/absences/print', [AbsenceReportPrintController::class, 'show'])->name('reports.absences.print');
    Route::get('registration-imports/failures/{file}', [RegistrationImportFailuresController::class, 'show'])
        ->whereUuid('file')
        ->middleware('signed')
        ->name('registration-imports.failures');
});

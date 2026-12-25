<?php

use App\Http\Controllers\AdminBookingController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminFerryController;
use App\Http\Controllers\AdminPortController;
use App\Http\Controllers\AdminScheduleController;
use App\Http\Controllers\AdminSeatController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DemoGatewayController;
use App\Http\Controllers\FaresController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IdCheckController;
use App\Http\Controllers\PassengerController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentMethod;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\SchedulesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Back-office accounts are created by an administrator, never by public sign-up
Auth::routes(['register' => false]);

// Payment gateway webhook: no session, no CSRF token; authenticated by its signature
Route::post('/webhook/payment', [PaymentMethod::class, 'handleWebhook'])->name('booking.webhook');

// Seat states for open booking pages, asked for every 2 to 3 seconds: no session or cookies, only a signed address
Route::get('/seats/live', [SchedulesController::class, 'live'])->withoutMiddleware('web')->middleware(['throttle:seats-live', 'signed:relative'])->name('seats.live');

Route::get('/', fn () => Auth::check() ? redirect()->route('admin.home') : app(GuestController::class)->home());

Route::fallback(fn () => response()->view('errors.404', [], 404));

// Public site
Route::middleware('guest')->group(function () {
    Route::redirect('/home', '/')->name('home');

    Route::get('/contact', [GuestController::class, 'contactusIndex'])->name('contact');
    Route::post('/contact/send', [GuestController::class, 'messageSubmit'])->name('send.message');

    Route::get('/vessels', [GuestController::class, 'accommodationIndex'])->name('accommodation');
    Route::redirect('/acccommodation', '/vessels', 301); // the old misspelt address may be bookmarked

    Route::get('/guideline/booking', [GuestController::class, 'bookingGuide'])->name('guide.booking');
    Route::get('/guideline/rebooking', [GuestController::class, 'rebookingGuide'])->name('guide.rebooking');

    // Photo credits (the licences of the site's photos require visible attribution)
    Route::view('/credits', 'credits')->name('credits');

    // Booking: search, sailing, passengers, payment
    Route::get('/booking/search', [BookingController::class, 'index'])->name('booking.search.show');
    // GET shows the sailings of the trip already in the session, so a refresh or Back keeps working
    Route::match(['get', 'post'], '/booking/schedule', [SchedulesController::class, 'search'])->name('booking.schedule.show');
    Route::match(['get', 'post'], '/booking/passenger', [PassengerController::class, 'input'])->name('booking.passenger.show');
    Route::match(['get', 'post'], '/booking/payment', [PaymentController::class, 'payment'])->name('booking.payment.show');
    Route::post('/booking/process', [PaymentController::class, 'paymentProcess'])->middleware('throttle:checkout')->name('booking.payment.process');
    Route::post('/booking/cargo/remove', [PaymentController::class, 'removeCargo'])->name('booking.cargo.remove');

    // The ID that proves a discounted fare, by passenger number of the form
    Route::post('/booking/id-check/{passenger}', [IdCheckController::class, 'check'])->middleware('throttle:id-check')->whereNumber('passenger')->name('booking.id.check');
    Route::post('/booking/id-check/{passenger}/staff', [IdCheckController::class, 'staff'])->middleware('throttle:id-check')->whereNumber('passenger')->name('booking.id.staff');

    // Demo payment gateway: stands in for a provider's hosted checkout page
    Route::get('/pay/{checkout}', [DemoGatewayController::class, 'show'])->name('gateway.show');
    Route::post('/pay/{checkout}', [DemoGatewayController::class, 'pay'])->name('gateway.pay');

    Route::get('/booking/otc', [PaymentMethod::class, 'OTCBooking'])->name('booking.otc');
    Route::get('/booking/success', [PaymentMethod::class, 'paymentSuccess'])->name('booking.success');
    Route::get('/booking/online', [PaymentMethod::class, 'OnlinePaymentBooking'])->name('booking.online');

    Route::get('/booking/manage', [BookingController::class, 'manageBooking'])->name('booking.manage.show');
    Route::get('/booking/manage/success', [BookingController::class, 'rebookSuccess'])->name('booking.rebook.success');

    // Everything that opens a booking by its reference is rate limited, so references cannot be guessed
    Route::middleware('throttle:lookup')->group(function () {
        Route::post('/booking/manage/find', [BookingController::class, 'findBooking'])->name('booking.manage.find');
        Route::get('/booking/manage/seat/{booking}/{reference}', [BookingController::class, 'bookingSeat'])->name('booking.seats');
        Route::get('/booking/manage/rebook/{booking}/{reference}/{schedule}', [BookingController::class, 'bookingRebook'])->name('booking.rebook');
        Route::get('/booking/manage/rebook/payment/{booking}/{reference}/{schedule}', [BookingController::class, 'processBooking'])->name('booking.rebook.payment');
        Route::post('/booking/manage/rebook/payment/process/{booking}/{schedule}/', [BookingController::class, 'processPayment'])->name('booking.rebook.payment-process');
        Route::get('/generate-pdf', [PdfController::class, 'GeneratePDF'])->name('generate.pdf');
    });
});

// The staff side was a copy of the admin side; old bookmarks land on the shared pages
Route::get('/staff/{page?}', fn (string $page = '') => redirect(rtrim("/admin/$page", '/')))->where('page', '.*');

// Back office. Every group names the ability it needs (User::ABILITIES); the sidebar uses the same keys.
Route::prefix('admin')->middleware(['auth', 'can:office'])->group(function () {
    Route::get('/', [HomeController::class, 'adminHome'])->name('admin.home');

    Route::middleware('can:bookings')->group(function () {
        Route::get('/bookings', [AdminController::class, 'bookingIndex'])->name('admin.booking');
        Route::get('/bookings/add', [AdminBookingController::class, 'addBookingForm'])->name('admin.booking.add');
        Route::get('/bookings/edit/{booking}', [AdminBookingController::class, 'editBookingForm'])->name('admin.booking.edit');
        Route::post('/booking/edit/process/{booking}', [AdminBookingController::class, 'updateBooking'])->name('admin.booking.edit-process');
        Route::get('/booking/generate-pdf', [PdfController::class, 'GeneratePDF'])->name('admin.generate.pdf');
        Route::view('/discounts', 'admin.discounts.index')->name('admin.discounts');
        Route::get('/discounts/{check}/photo', [IdCheckController::class, 'photo'])->whereNumber('check')->name('admin.discounts.photo');
        Route::post('/discounts/passenger/{passenger}', [IdCheckController::class, 'decide'])->whereNumber('passenger')->name('admin.discounts.decide');
    });

    Route::get('/records/payment', [AdminController::class, 'paymentIndex'])->middleware('can:cashier')->name('admin.record.payment');
    Route::get('/records/passenger', [AdminController::class, 'passengerIndex'])->middleware('can:passengers')->name('admin.record.passenger');
    Route::get('/records/contact', [AdminController::class, 'contactIndex'])->middleware('can:contacts')->name('admin.record.contact');
    Route::get('/messages', [AdminController::class, 'messageIndex'])->middleware('can:messages')->name('admin.message');

    Route::middleware('can:scan')->group(function () {
        Route::get('/scan', [UserController::class, 'scanTickets'])->name('admin.scan');
        Route::post('/scan/check-booking',[UserController::class, 'admincheckBooking'])->name('admin.check.booking');
        Route::view('/boarding', 'admin.boarding.index')->name('admin.boarding');
    });

    Route::view('/cargo', 'admin.cargo.index')->middleware('can:cargo')->name('admin.cargo');

    Route::middleware('can:schedules')->group(function () {
        Route::get('/schedules', [AdminController::class, 'scheduleIndex'])->name('admin.schedule');
        Route::get('/schedules/{schedule}/seats', [AdminSeatController::class, 'seatList'])->name('admin.schedule.seats');
    });

    Route::middleware('can:sailings')->group(function () {
        Route::get('/schedules/add', [AdminScheduleController::class, 'addScheduleForm'])->name('admin.schedule.add');
        Route::get('/schedules/ferry-info', [AdminScheduleController::class, 'ferryInfo'])->name('admin.schedule.ferry-info');
        Route::post('/schedules/add/process', [AdminScheduleController::class, 'createSchedule'])->name('admin.schedule.add-process');
        Route::get('/schedules/edit/{schedule}', [AdminScheduleController::class, 'editScheduleForm'])->name('admin.schedule.edit');
        Route::post('/schedules/edit/{schedule}/process', [AdminScheduleController::class, 'updateSchedule'])->name('admin.schedule.edit-process');
        Route::delete('/schedules/delete/{schedule}', [AdminScheduleController::class, 'deleteSchedule'])->name('admin.schedule.delete');
        Route::delete('/schedules/{schedule}/seats/delete-all', [AdminSeatController::class, 'seatDeleteAll'])->name('admin.schedule.seats-deleteall');
        Route::post('/schedules/{schedule}/seats/add', [AdminSeatController::class, 'createAllSeats'])->name('admin.schedule.seats.add-process');
        Route::post('/schedules/seats/edit/{seat}', [AdminSeatController::class, 'editSeat'])->name('admin.schedule.seats.edit');
    });

    Route::middleware('can:fleet')->group(function () {
        Route::get('/ferries', [AdminController::class, 'ferryIndex'])->name('admin.ferry');
        Route::get('/ferries/add', [AdminFerryController::class, 'addFerryForm'])->name('admin.ferry.add');
        Route::post('/ferries/add/process', [AdminFerryController::class, 'createFerry'])->name('admin.ferry.add-process');
        Route::get('/ferries/edit/{ferry}', [AdminFerryController::class, 'editFerryForm'])->name('admin.ferry.edit');
        Route::post('/ferries/edit/process/{ferry}', [AdminFerryController::class, 'updateFerry'])->name('admin.ferry.edit-process');
        Route::delete('/ferries/delete/{ferry}', [AdminFerryController::class, 'deleteFerry'])->name('admin.ferry.delete');
        Route::post('/ferries/add-fare', [AdminFerryController::class, 'addFare'])->name('ferry.addfare');
        Route::post('/ferries/edit-fare', [AdminFerryController::class, 'fareEdit'])->name('ferry.editfare');
        Route::delete('/ferries/fares/{id}', [AdminFerryController::class, 'fareDelete'])->name('ferry.deletefare');

        Route::get('/ports', [AdminController::class, 'portIndex'])->name('admin.port');
        Route::post('/ports/add-port', [AdminPortController::class, 'addPort'])->name('admin.port.addport');
        Route::post('/ports/edit-port', [AdminPortController::class, 'editPort'])->name('admin.port.editport');
        Route::delete('/port/delete/{port}', [AdminPortController::class, 'deleteport'])->name('admin.port.delete');
    });

    Route::middleware('can:users')->group(function () {
        Route::get('/users', [AdminController::class, 'userIndex'])->name('admin.user');
        Route::get('/users/add', [AdminUserController::class, 'addUserForm'])->name('admin.user.add');
        Route::post('/users/add/process', [AdminUserController::class, 'createUser'])->name('admin.user.add-process');
        Route::get('/users/edit/{user}', [AdminUserController::class, 'editUserForm'])->name('admin.user.edit');
        Route::post('/users/edit/process/{user}', [AdminUserController::class, 'updateUser'])->name('admin.user.edit-process');
        Route::delete('/users/delete/{user}', [AdminUserController::class, 'deleteUser'])->name('admin.user.delete');
    });

    Route::middleware('can:settings')->group(function () {
        Route::get('/settings/{tab?}', [SettingsController::class, 'index'])->name('admin.settings');
        Route::post('/settings/{tab}/save', [SettingsController::class, 'save'])->name('admin.settings.save');
        Route::post('/update/logo', [UserController::class, 'logoUpdate'])->name('admin.update.logo');
        Route::post('/update/fee', [UserController::class, 'updateRebookingFee'])->name('admin.update.fee');
        Route::post('/settings/add-accommodation', [FaresController::class, 'addAccommodation'])->name('admin.accommodation.add');
        Route::post('/settings/edit-accommodation', [FaresController::class, 'editAccommodation'])->name('admin.accommodation.edit');
        Route::delete('/settings/delete/{accommodation}', [FaresController::class, 'deleteAcommodation'])->name('admin.accommodation.delete');
        Route::post('/settings/socials', [SocialController::class, 'update'])->name('admin.socials.update');
        Route::post('/settings/cargo-rate/add', [FaresController::class, 'addCargoRate'])->name('admin.cargo-rate.add');
        Route::post('/settings/cargo-rate/starter', [FaresController::class, 'starterCargoRates'])->name('admin.cargo-rate.starter');
        Route::delete('/settings/cargo-rate/{rate}', [FaresController::class, 'deleteCargoRate'])->name('admin.cargo-rate.delete');
        Route::post('/settings/cargo-rate/edit',[FaresController::class, 'editCargoRate'])->name('admin.cargo-rate.edit');
    });
});

<?php

// Loaded inside the existing customer-token and customer-onboarding route groups.
use App\Features\Concerts\Controllers\DirectorReviewController;
use App\Features\Customers\Controllers\CustomerCompetitionSelectionController;
use App\Features\Customers\Controllers\CustomerConcertGalleryController;
use App\Features\Customers\Controllers\CustomerConcertPhotoSelectionController;
use App\Features\Customers\Controllers\CustomerMediaLibraryController;
use App\Features\Customers\Controllers\CustomerMessagesController;
use App\Features\Customers\Controllers\CustomerMobileBookingController;
use App\Features\Customers\Controllers\CustomerMobileCommerceController;
use App\Features\Customers\Controllers\CustomerMobileConcertDeliveryController;
use App\Features\Customers\Controllers\CustomerMobileConcertGalleryController;
use App\Features\Customers\Controllers\CustomerMobileFamilyController;
use App\Features\Customers\Controllers\CustomerMobileInboxController;
use App\Features\Customers\Controllers\CustomerMobileLibraryController;
use App\Features\Customers\Controllers\CustomerMobileMediaController;
use App\Features\Customers\Controllers\CustomerMobilePushDeviceController;
use App\Features\Customers\Controllers\CustomerMobileStudioController;
use App\Features\Customers\Controllers\CustomerMobileVideoSaveController;
use App\Features\Customers\Controllers\CustomerStudioCommunicationController;
use App\Features\Customers\Controllers\SeenRecommendedRoutinesController;
use App\Features\StudioBilling\Controllers\CustomerStudioInvoiceController;
use App\Features\Studios\Controllers\StudioEventFileController;
use Illuminate\Support\Facades\Route;

Route::get('gallery', [CustomerMobileLibraryController::class, 'index'])->name('gallery');
Route::get('concerts/{concert}/media/{asset}/mobile-version', [CustomerMobileVideoSaveController::class, 'concert'])->name('concerts.mobile-version');
Route::get('concerts/{concert}/media/{asset}/mobile-version/content', [CustomerMobileVideoSaveController::class, 'concertContent'])->name('concerts.mobile-version.content');
Route::post('concerts/{concert}/media/{asset}/mobile-version/save', [CustomerMobileVideoSaveController::class, 'concertSave'])->middleware('throttle:30,1')->name('concerts.mobile-version.save');
Route::get('purchases/{entitlement:uuid}/assets/{asset}/mobile-version', [CustomerMobileVideoSaveController::class, 'purchase'])->name('gallery.mobile-version');
Route::get('purchases/{entitlement:uuid}/assets/{asset}/mobile-version/content', [CustomerMobileVideoSaveController::class, 'purchaseContent'])->name('gallery.mobile-version.content');
Route::post('purchases/{entitlement:uuid}/assets/{asset}/mobile-version/save', [CustomerMobileVideoSaveController::class, 'purchaseSave'])->middleware('throttle:30,1')->name('gallery.mobile-version.save');
Route::get('library/{kind}/{event}', [CustomerMobileLibraryController::class, 'album'])
    ->whereIn('kind', ['competition', 'concert'])->whereUuid('event')->name('library.show');
Route::get('library/{kind}/{event}/assets/{asset}/thumbnail', [CustomerMediaLibraryController::class, 'thumbnail'])
    ->whereIn('kind', ['competition', 'concert'])->whereUuid(['event', 'asset'])->name('library.thumbnail');
Route::get('library/{kind}/{event}/assets/{asset}/preview', [CustomerMobileLibraryController::class, 'preview'])
    ->whereIn('kind', ['competition', 'concert'])->whereUuid(['event', 'asset'])->name('library.preview');
Route::get('orders', [CustomerMobileLibraryController::class, 'orders'])->name('orders.index');
Route::get('orders/{order}', [CustomerMobileLibraryController::class, 'order'])->whereUuid('order')->name('orders.show');
Route::post('competitions/{schedulingEvent}/recommended/seen', SeenRecommendedRoutinesController::class)
    ->middleware('throttle:60,1')->name('recommended.seen');
Route::get('concerts/{concert}/photos', CustomerMobileConcertGalleryController::class)->name('concerts.photos.show');
Route::get('concerts/{concert}/photos/assets/{asset}', [CustomerConcertGalleryController::class, 'image'])
    ->whereUuid('asset')->name('concerts.photos.image');

Route::get('cart', [CustomerMobileCommerceController::class, 'cart'])->name('cart');
Route::get('competitions/{schedulingEvent}/improvisation', [CustomerMobileMediaController::class, 'improvisation'])->name('competitions.improvisation');
Route::get('favourites', [CustomerMobileCommerceController::class, 'favourites'])->name('favourites');
Route::post('competitions/{schedulingEvent}/selections', [CustomerCompetitionSelectionController::class, 'store'])->name('competitions.selections');
Route::post('competitions/{schedulingEvent}/selections/photos', [CustomerMobileCommerceController::class, 'photos'])->name('competitions.selections.photos');
Route::post('concerts/{concert}/selections', [CustomerConcertPhotoSelectionController::class, 'store'])->name('concerts.selections');
Route::post('checkout', [CustomerMobileCommerceController::class, 'checkout'])->middleware('throttle:10,1')->name('checkout');
Route::post('orders/{order}/test-payment', [CustomerMobileCommerceController::class, 'pay'])->middleware('throttle:10,1')->name('orders.test-payment');
Route::get('orders/{order}/fulfilment', [CustomerMobileCommerceController::class, 'show'])->name('orders.fulfilment');
Route::get('orders/{order}/invoice', [CustomerMobileCommerceController::class, 'invoice'])->name('orders.invoice');
Route::get('orders/{order}/photo-zips', [CustomerMobileCommerceController::class, 'zipStatus'])->name('orders.zip.status');
Route::post('orders/{order}/photo-zips/{part}', [CustomerMobileCommerceController::class, 'prepareZip'])->where('part', '[a-f0-9]{64}')->middleware('throttle:10,1')->name('orders.zip.prepare');
Route::get('orders/{order}/photo-zips/{part}/download', [CustomerMobileCommerceController::class, 'downloadZip'])->where('part', '[a-f0-9]{64}')->name('orders.zip.download');
Route::get('purchases/{entitlement:uuid}/assets/{asset}/download', [CustomerMobileCommerceController::class, 'download'])->name('gallery.download');
Route::get('family', [CustomerMobileFamilyController::class, 'index'])->name('family');
Route::post('family', [CustomerMobileFamilyController::class, 'store'])->middleware('throttle:30,1')->name('family.store');
Route::post('family/invitations/{member}/accept', [CustomerMobileFamilyController::class, 'accept'])->middleware('throttle:10,1')->name('family.accept');
Route::get('concerts/{concert}/family-sharing', [CustomerMobileFamilyController::class, 'shares'])->name('family.shares');
Route::post('concerts/{concert}/family-sharing', [CustomerMobileFamilyController::class, 'share'])->middleware('throttle:10,1')->name('family.shares.store');
Route::post('concerts/{concert}/family-sharing/{share}/renew', [CustomerMobileFamilyController::class, 'renew'])->middleware('throttle:10,1')->name('family.shares.renew');
Route::delete('concerts/{concert}/family-sharing/{share}', [CustomerMobileFamilyController::class, 'revoke'])->name('family.shares.revoke');
Route::get('recommendations', [CustomerMobileInboxController::class, 'recommendations'])->name('recommendations');
Route::get('competitions/{schedulingEvent}/recommended', [CustomerMobileInboxController::class, 'routines'])->name('recommended');
Route::get('notifications', [CustomerMobileInboxController::class, 'notifications'])->name('notifications');
Route::post('notifications/{notification}/read', [CustomerMessagesController::class, 'read'])->name('notifications.read');
Route::post('push-devices', [CustomerMobilePushDeviceController::class, 'store'])->name('push-devices.store');
Route::delete('push-devices/{device}', [CustomerMobilePushDeviceController::class, 'destroy'])->name('push-devices.destroy');
Route::get('messages', [CustomerMobileInboxController::class, 'threads'])->name('messages');
Route::post('messages', [CustomerMobileInboxController::class, 'store'])->middleware('throttle:10,1')->name('messages.store');
Route::get('messages/{conversation}', [CustomerMobileInboxController::class, 'thread'])->name('messages.show');
Route::post('messages/{conversation}/replies', [CustomerMobileInboxController::class, 'reply'])->middleware('throttle:10,1')->name('messages.reply');
Route::get('message-attachments/{message}', [CustomerMessagesController::class, 'attachment'])->name('messages.attachment');
Route::get('help', [CustomerMobileInboxController::class, 'help'])->name('help');
Route::post('help/{article}/feedback', [CustomerMobileInboxController::class, 'feedback'])->middleware('throttle:30,1')->name('help.feedback');

Route::get('profile', [CustomerMobileStudioController::class, 'profile'])->name('profile.show');
Route::get('studios/search', [CustomerMobileStudioController::class, 'search'])->name('studios.search');
Route::get('studios/{studio}/hub', [CustomerMobileStudioController::class, 'hub'])->name('studio-hub');
Route::get('studios/{studio}/events/{schedulingEvent}', [CustomerMobileStudioController::class, 'event'])->name('studio-hub.event');
Route::post('studios/{studio}/messages', [CustomerMobileStudioController::class, 'message'])->middleware('throttle:10,1')->name('studio-hub.messages.store');
Route::post('studios/{studio}/messages/{source}/{message}/read', [CustomerStudioCommunicationController::class, 'read'])->whereIn('source', ['email', 'message'])->whereUuid('message')->name('studio-hub.messages.read');
Route::get('studios/{studio}/attachments/{attachment}', [CustomerStudioCommunicationController::class, 'attachment'])->name('studio-hub.attachment');
Route::post('studios/{studio}/events/{schedulingEvent}/requirements', [CustomerMobileStudioController::class, 'requirements'])->name('studio-hub.requirements');
Route::post('studios/{studio}/events/{schedulingEvent}/changes', [CustomerMobileStudioController::class, 'change'])->middleware('throttle:10,1')->name('studio-hub.changes');
Route::get('studio-review/{schedulingEvent}', [CustomerMobileStudioController::class, 'review'])->name('studio-review.show');
Route::post('studio-review/{schedulingEvent}/feedback', [CustomerMobileStudioController::class, 'feedback'])->middleware('throttle:10,1')->name('studio-review.feedback');
Route::post('studio-review/{schedulingEvent}/release', [CustomerMobileStudioController::class, 'release'])->middleware('throttle:10,1')->name('studio-review.release');
Route::get('studio-review/{schedulingEvent}/programme', [DirectorReviewController::class, 'programme'])->name('studio-review.programme');
Route::get('studio-review/{schedulingEvent}/videos/{file}', [DirectorReviewController::class, 'video'])->whereUuid('file')->name('studio-review.video');
Route::get('studio-review/{schedulingEvent}/videos/{file}/download', [DirectorReviewController::class, 'download'])->whereUuid('file')->name('studio-review.download');
Route::get('studios/{studio}/invoices', [CustomerMobileStudioController::class, 'invoices'])->name('studio-invoices');
Route::get('studios/{studio}/invoices/{studioInvoice}', [CustomerMobileStudioController::class, 'invoice'])->name('studio-invoices.show');
Route::get('studios/{studio}/invoices/{studioInvoice}/pdf', [CustomerStudioInvoiceController::class, 'pdf'])->name('studio-invoices.pdf');
Route::post('studios/{studio}/invoices/{studioInvoice}/bank-transfer', [CustomerMobileStudioController::class, 'transfer'])->middleware('throttle:10,1')->name('studio-invoices.transfer');

Route::get('studios/{studio}/bookings', [CustomerMobileBookingController::class, 'index'])->name('studio-bookings');
Route::post('studios/{studio}/bookings', [CustomerMobileBookingController::class, 'store'])->middleware('throttle:5,1')->name('studio-bookings.store');
Route::post('studios/{studio}/booking-draft', [CustomerMobileBookingController::class, 'draft'])->name('studio-bookings.draft');
Route::get('studios/{studio}/bookings/{concertBooking}', [CustomerMobileBookingController::class, 'show'])->name('studio-bookings.show');
Route::post('studios/{studio}/bookings/{concertBooking}/families', [CustomerMobileBookingController::class, 'families'])->name('studio-bookings.families');
Route::get('studio-files/{studioEventFile}', [StudioEventFileController::class, 'download'])->name('studio-files.download');
Route::get('library/{kind}/{event}/photo-zip', [CustomerMediaLibraryController::class, 'downloadAll'])->whereIn('kind', ['competition', 'concert'])->whereUuid('event')->middleware('throttle:5,1')->name('library.zip');

Route::get('concerts/{concert}/programme', [CustomerMobileConcertDeliveryController::class, 'programme'])->name('concerts.programme');

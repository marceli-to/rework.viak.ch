<?php

declare(strict_types=1);

use App\Swops\Elis\ElisDeliveryNotice;
use Tests\Feature\Swops\Support\Fixtures;

// Our own short mail after an eLIS delivery: where the licence came from, never the key.

beforeEach(fn () => Fixtures::manage());

$notice = function (): ElisDeliveryNotice {
	$order = Fixtures::rhinoOrder('91001', [Fixtures::RHINO_UPGRADE, Fixtures::MXO]);
	$order->update(['delivery_email' => 'lizenz@example.test']);

	return new ElisDeliveryNotice($order->refresh(), [$order->items[0]->id]);
};

it('says where the licence came from and where to look for it', function () use ($notice) {
	$mail = $notice();

	$mail->assertHasSubject('Deine Rhino-Lizenz – Bestellung 091001');
	$mail->assertSeeInHtml('sales@mcneel.com');
	$mail->assertDontSeeInHtml('McNeel Electronic License Delivery');    // eLIS may title its mail in German
	$mail->assertSeeInHtml('Spam-Ordner');
	$mail->assertSeeInHtml('lizenz@example.test');
	$mail->assertSeeInHtml('2 × RHN-1013 Jahresmietlizenz');
	$mail->assertDontSeeInHtml('MXO-1');
	$mail->assertSeeInHtml(config('swops.elis.course_url'), false);
	expect($mail->render())->not->toContain('ß');
});

it('points to the Rhino courses and offers no voucher, whatever is set', function () use ($notice) {
	config(['swops.elis.voucher_code' => 'RHINO-50']);

	$mail = $notice();

	$mail->assertSeeInHtml('Rhino-Kurse');
	$mail->assertDontSeeInHtml('Gutschein');
	$mail->assertDontSeeInHtml('RHINO-50');
});

it('sends the low-stock mail to the VIAK mailbox unless set otherwise', function () {
	expect((require config_path('swops.php'))['elis']['alert_to'])->toBe(env('SWOPS_ELIS_ALERT_TO', 'baumberger@viak.ch'));
});

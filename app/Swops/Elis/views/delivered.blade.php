{{--
	Our mail after an eLIS delivery ([[ElisDeliveryNotice]]): no licence key, eLIS's own mail has it.
	A draft until VIAK approves the wording. No voucher (VIAK, 2026-12-18): only the link to the Rhino page.
--}}
@component('mail::message')
<h1>Deine Rhino-Lizenz – Bestellung {{ $order->number }}</h1>
<p>Guten Tag {{ $user?->name }}</p>
<p>Vielen Dank für Deine Bestellung. McNeel hat Deine Lizenz soeben geliefert: in einer separaten E-Mail von <strong>sales@mcneel.com</strong>, an {{ $address }}. Sie enthält den Lizenzschlüssel und den Link zum Download.</p>
<p>Falls die E-Mail nicht in Deinem Posteingang ist, schau bitte im Spam-Ordner nach.</p>
<table class="content-table" cellpadding="0" cellspacing="0">
  <tr>
    <td width="120">Bestellung</td>
    <td>{{ $order->number }}</td>
  </tr>
  <tr>
    <td>Software</td>
    <td>@foreach ($lines as $line){{ $line->quantity }} × {{ $line->title }}@if (! $loop->last)<br>@endif @endforeach</td>
  </tr>
  <tr>
    <td>Lizenzen an</td>
    <td>{{ $address }}</td>
  </tr>
</table>
@if ($course)
<p>Möchtest Du Rhino von Grund auf lernen oder Dein Wissen vertiefen? Unsere Rhino-Kurse in Zürich: <a href="{{ $course }}" target="_blank" style="color: #000000; font-weight:bold">{{ preg_replace('#^https?://#', '', $course) }}</a></p>
@endif
<p>Bei Fragen antworte einfach auf diese E-Mail.</p>
@include('mail.partials.signature')
@endcomponent

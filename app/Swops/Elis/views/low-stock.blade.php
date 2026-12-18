{{--
	The low-stock warning to VIAK's own mailbox ([[ElisLowStock]]). $low: eLIS product id => licences left.
--}}
@component('mail::message')
<h1>eLIS-Lager knapp</h1>
<p>Im eLIS-Lager von McNeel sind von diesen Produkten nur noch wenige Lizenzen an Lager:</p>
<table class="content-table" cellpadding="0" cellspacing="0">
@foreach ($low as $product => $left)
  <tr>
    <td width="120">{{ $product }}</td>
    <td>{{ $left }} an Lager</td>
  </tr>
@endforeach
</table>
<p>Software Ops kann kein Lager nachbestellen: Bitte das nächste Paket bei McNeel Europe bestellen. Ohne Lager wartet eine bezahlte Rhino-Bestellung, bis jemand sie von Hand liefert.</p>
<p><a href="{{ $dashboard }}" target="_blank" style="color: #000000; font-weight:bold">Software Ops öffnen</a></p>
@endcomponent

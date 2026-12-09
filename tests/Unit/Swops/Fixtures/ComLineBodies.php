<?php

declare(strict_types=1);

namespace Tests\Unit\Swops\Fixtures;

/**
 * Synthetic ComLine mail texts, copied from `flow/tests/test_comline_mail.py`. Lines end in "\r"
 * exactly as in the Python constants. The item prices are round made-up values (the parser never
 * reads the price column).
 */
final class ComLineBodies
{
	public const CONFIRMATION_BODY = "Sehr geehrter Kunde,\r\rvielen Dank fuer Ihre Bestellung.\rBestellt von: \r"
		."Ihre Kundennummer: 15000001\rIhre Bestellnummer: 91001 / Muster AG\r"
		."Unsere Auftragsnummer lautet: 57000001\r\rFolgende Positionen wurden bestellt:\r\r"
		."Menge/Artikel/Preis/Bezeichnung/HerstArtNr\r"
		."1/ZS-653192/100,00/Maxon One Renewal (NFL) (1Y) */R-MXO-Y\r"
		."2/ZS-670008/200,00/Chaos V-Ray Premium Annual */CS00PRANSCL001\r"
		."\rLieferadresse:\rMuster AG";

	public const STATUS_BODY = "Sehr geehrter Kunde,\rIhre Bestellnummer: 91001\rLieferanschrift:\rMuster AG\r\r"
		."Menge/Artikel/Bezeichnung/HerstArtNr\r"
		."1/ZS-653192/Maxon One Renewal (NFL) (1Y) */R-MXO-Y\r\r"
		."Die Ware wird voraussichtlich heute unser Lager verlassen\r\r"
		."Versandart: ESD - Electronic Software Distribution\rErhalten Sie diese email nach 17.00 Uhr";

	public const INVOICE_BODY = "Ihre Kundennummer: 15000001\rIhre Bestellnummer: 91001\r\rSehr geehrter Kunde,";

	public const CONF_SUBJECT = 'Ihre ComLine Bestellung vom 03.11.2026';

	public const STATUS_SUBJECT = 'Lieferstatus zu Ihrem ComLine-Auftrag 57000001';

	public const INVOICE_SUBJECT = 'Ihre ComLine Rechnung 38000001 | 15000001 | 91001';
}

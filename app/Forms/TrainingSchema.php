<?php

declare(strict_types=1);

namespace App\Forms;

/**
 * *Seiteninhalte → Firmenschulung* ([[04-content]]): the top of Firmenschulung,
 * its heading and the text under it (Oliver, 2026-12-08: he looked for the
 * text in the dashboard to change it himself). The defaults are his text of
 * that day, so the page reads it until someone edits it. Kept on
 * `Page::for('firmenschulung')`, the copy in `content`, beside the page's
 * testimonials.
 */
final class TrainingSchema extends Schema
{
	public function fields(): array
	{
		return [
			Field::text('heading')->label('Titel')->required(),
			Field::richtext('text')->label('Text')->required(),
		];
	}

	public function defaults(): array
	{
		return [
			'heading' => 'Individualschulungen für Firmen und Einzelpersonen',
			'text' => '<p>Unsere Individualschulungen werden auf spezifische Bedürfnisse einer Firma, auf ein Projekt einer Einzelperson oder eines Teams zugeschnitten.</p>'
				.'<p>Was ist Ihr Thema?<br>Gemeinsam finden wir in unserem Netzwerk die perfekte Kursleitung für individuelle Fragen und Begleitungen zu Themen wie 3D-Modellierung, Visualisierung, Animation und Bearbeitung. Gerne stellen wir ein individuell auf Ihre Bedürfnisse abgestimmtes Angebot zusammen.</p>'
				.'<p>Wir freuen uns auf Ihre <a href="mailto:hallo@visualisierungs-akademie.ch">Nachricht</a> oder Ihren <a href="tel:+41435014040">Anruf</a>.</p>',
		];
	}
}

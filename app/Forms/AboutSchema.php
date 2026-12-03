<?php

declare(strict_types=1);

namespace App\Forms;

/**
 * *Seiteninhalte → Über uns* ([[04-content]]): the top of *Über uns*, its
 * sublead under the page title and the text beside it (Oliver, 2026-12-03:
 * the heading moves left as a sublead, so the aside is not empty, and VIAK
 * edits the text). The defaults are Oliver's document of that day
 * (`ueber.docx`), so the page reads it until someone edits it. Kept on
 * `Page::for('about')`, the copy in `content`.
 */
final class AboutSchema extends Schema
{
	public function fields(): array
	{
		return [
			Field::text('lead')->label('Sublead')->required(),
			Field::richtext('text')->label('Text')->required(),
		];
	}

	public function defaults(): array
	{
		return [
			'lead' => 'Seit 20 Jahren dabei und doch brandneu!',
			'text' => '<p>Von Michael Meier und Dr. Remo Burkhard als vasp datatecture GmbH gegründet, war die Visualisierungs-Akademie Schweiz von Beginn weg auf das Thema Visualisierung fokussiert, dem Wissens- oder Informationstransfer mittels visuellen Erlebnissen.</p>'
				."<p>Mit dem Anbieten von Schulungen wurden wir schon früh vertraut, denn noch vor Firmengründung fanden 2002 bereits die ersten Seminare unter dem Titel '2sek Manager' statt.</p>"
				.'<p>In den Folgejahren hat sich, parallel zu Seminaren, Beratungs- und Visualisierungsprojekten, aus der schnell wachsenden Verwendung von CAD und 3D-Software heraus die schweizweit vielseitigste, unabhängige Plattform für Visualisierungssoftware entwickelt: 3D-Software.ch, welche von Beginn weg von Oliver Schmid geleitet wurde.</p>'
				.'<p>Mit dem Eintritt von Oliver Baumberger wurde der eigenständige Webshop 3D-Software.ch in die Visualisierungs-Akademie integriert und unter einem Dach als Kompetenzzentrum für digitales Gestalten weitergeführt. Heute bieten wir aus einer Hand Software-Lizenzen und Schulungen für kreative GestalterInnen an.</p>',
		];
	}
}

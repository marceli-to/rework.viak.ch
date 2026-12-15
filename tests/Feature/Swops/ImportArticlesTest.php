<?php

declare(strict_types=1);

use App\Swops\Models\SupplierArticle;

$articlesFile = function (): string {

	$path = tempnam(sys_get_temp_dir(), 'swops');
	file_put_contents($path, json_encode([
		'MXO-1' => ['article_no' => 'MXO-Y', 'comline_title' => 'Maxon One', 'source_file' => 'a.csv'],
		'CHA-1' => ['article_no' => 'CS00PRANSCL001', 'comline_title' => 'V-Ray', 'source_file' => 'b.csv', 'uncertain' => true],
	]));

	return $path;
};

it('imports the supplier articles and marks uncertain ones unchecked', function () use ($articlesFile) {
	$path = $articlesFile();

	$this->artisan('swops:import-articles', ['path' => $path])
		->expectsOutput('2 articles, 1 unchecked')
		->assertExitCode(0);

	$maxon = SupplierArticle::where('sku', 'MXO-1')->first();
	expect(SupplierArticle::count())->toBe(2)
		->and([$maxon->checked, $maxon->article_no, $maxon->source])->toBe([true, 'MXO-Y', 'a.csv'])
		->and(SupplierArticle::where('sku', 'CHA-1')->first()->checked)->toBeFalse();
	unlink($path);
});

it('imports twice without duplicating', function () use ($articlesFile) {
	$path = $articlesFile();
	$this->artisan('swops:import-articles', ['path' => $path])->assertExitCode(0);
	$this->artisan('swops:import-articles', ['path' => $path])->assertExitCode(0);

	expect(SupplierArticle::count())->toBe(2);
	unlink($path);
});

it('fails on a missing file', function () {
	$this->artisan('swops:import-articles', ['path' => 'does-not-exist.json'])->assertExitCode(1);
});

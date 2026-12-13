<?php

use App\Models\Company;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Processors\PostgresProcessor;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Query\Processors\SQLiteProcessor;
use Tests\TestCase;

uses(TestCase::class);

function makeCompanyQueryForDriver(string $driver)
{
    $connection = $driver === 'pgsql'
        ? new PostgresConnection(fn () => null, '', '', ['driver' => 'pgsql'])
        : new SQLiteConnection(fn () => null, '', '', ['driver' => 'sqlite']);

    $connection->setQueryGrammar(
        $driver === 'pgsql' ? new PostgresGrammar($connection) : new SQLiteGrammar($connection)
    );
    $connection->setPostProcessor(
        $driver === 'pgsql' ? new PostgresProcessor : new SQLiteProcessor
    );

    $query = Company::query();
    $query->getQuery()->connection = $connection;
    $query->getQuery()->grammar = $connection->getQueryGrammar();
    $query->getQuery()->processor = $connection->getPostProcessor();

    return $query;
}

test('searchable scope splits multi-word terms, escapes wildcards, and adds trigram similarity on pgsql', function () {
    $query = makeCompanyQueryForDriver('pgsql')
        ->orderBy('name')
        ->search('joao 100%_silva', ['name', 'address_city']);

    $sql = $query->toSql();
    $bindings = $query->getBindings();

    expect($sql)
        ->toContain("unaccent(COALESCE(name, '')) ILIKE unaccent(?) ESCAPE '\\'")
        ->toContain("word_similarity(unaccent(?), unaccent(COALESCE(name, ''))) >= 0.45")
        ->toContain('GREATEST(similarity(unaccent(COALESCE(name, \'\')), unaccent(?)), similarity(unaccent(COALESCE(address_city, \'\')), unaccent(?))) DESC, "name" asc');

    expect($bindings)->toContain('%joao%')
        ->toContain('%100\\%\\_silva%');
});

test('searchable scope respects explicit ordering when prioritizeRelevance is false', function () {
    $query = makeCompanyQueryForDriver('pgsql')
        ->orderBy('name')
        ->search('agro', ['name'], false);

    $sql = $query->toSql();

    expect($sql)
        ->toContain('"name" asc, similarity(unaccent(COALESCE(name, \'\')), unaccent(?)) DESC');
});

test('searchable scope falls back cleanly to LIKE without postgres functions on sqlite', function () {
    $query = makeCompanyQueryForDriver('sqlite')
        ->search('joao silva', ['name']);

    $sql = $query->toSql();

    expect($sql)
        ->toContain("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '\\'")
        ->not->toContain('unaccent')
        ->not->toContain('similarity');

    expect($query->getBindings())->toBe(['%joao%', '%silva%']);
});

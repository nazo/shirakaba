<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Tenants;

use Shirakaba\Database\Reader;
use Shirakaba\Database\Writer;
use Shirakaba\Query\Delete;
use Shirakaba\Query\Insert;
use Shirakaba\Query\Select;

function queries(Reader $reader, Writer $writer): void
{
    $reader->fetchAll('SELECT id FROM projects WHERE id = ?', [1]);
    $reader->fetchAll('SELECT id FROM projects WHERE id = ? AND organisation_id = ?', [1, 2]);
    $reader->fetchAll('SELECT p.id FROM projects p JOIN organisations o ON o.id = p.organisation_id WHERE o.id = ?', [1]);
    $reader->fetchAll('SELECT p.id FROM projects p WHERE p."organisation_id" IN (1, 2)');
    $reader->fetchOne('SELECT id, organisation_id FROM notes WHERE id = ?', [1]);
    $writer->execute('INSERT INTO notes (organisation_id, body) VALUES (?, ?)', [1, 'x']);
    $writer->execute('UPDATE notes SET body = ? WHERE id = ?', ['x', 1]);
    Select::from('projects')->where('organisation_id', '=', 1)->fetchAll($reader);
    Select::from('projects')->where('id', '=', 1)->fetchAll($reader);
    Select::from('audit')->join('notes', 'notes.id', '=', 'audit.note_id')->where('notes.organisation_id', '=', 1)->fetchAll($reader);
    Delete::from('notes')->where('id', '=', 1)->execute($writer);
    Insert::into('notes')->values(['organisation_id' => 1, 'body' => 'x'])->execute($writer);
    $reader->fetchAll('SELECT * FROM audit');
    $query = Select::from('projects');
    $query->where('organisation_id', '=', 1)->fetchAll($reader);
    $reader->fetchAll('SELECT id FROM boards WHERE id = ?', [1]);
    $reader->fetchAll('SELECT id FROM labels WHERE organisation_id = ?', [1]);
}

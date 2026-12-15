<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Scopes;

use Shirakaba\Database\Reader;
use Shirakaba\Database\Writer;
use Shirakaba\Query\Insert;
use Shirakaba\Query\Select;

function tables(Reader $reader, Writer $writer, string $dynamic): void
{
    $reader->fetchAll('SELECT id, title FROM boards WHERE id = ?', [1]);
    $writer->execute('UPDATE "cards" SET title = ? WHERE id = ?', ['x', 1]);
    $reader->fetchAll('SELECT * FROM audit_log');
    $reader->fetchOne('SELECT l.id FROM audit_log l JOIN public.boards b ON b.id = l.board_id');
    Select::from('boards')->fetchAll($reader);
    Insert::into('audit_log')->values(['id' => 1])->execute($writer);
    Insert::into('cards')->values(['id' => 1])->execute($writer);
    Select::from('audit_log')->join('cards', 'cards.id', '=', 'audit_log.card_id')->fetchAll($reader);
    $reader->fetchAll($dynamic);
    $writer->execute('DELETE FROM Boards WHERE id = ?', [1]);
}

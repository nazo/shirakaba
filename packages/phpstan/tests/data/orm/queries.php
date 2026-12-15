<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Orm;

use Shirakaba\Database\Reader;
use Shirakaba\Database\Writer;
use Shirakaba\Orm\Entities;

function queries(Reader $db, Writer $writer): void
{
    Entities::query(Note::class)->where('body', '=', 'x')->orderBy('id')->fetchAll($db);
    Entities::query(Note::class)->where('title', '=', 'x')->fetchAll($db);
    Entities::query(Note::class)->where('pinned', '=', 'yes')->fetchAll($db);
    Entities::query(Note::class)->whereIn('authorId', [1, 2])->orderBy('created')->fetchAll($db);
    Entities::query(Note::class)->with('author', 'replies.author')->projectAll(NoteView::class, $db);
    Entities::query(Note::class)->with('autor')->projectAll(NoteView::class, $db);
    Entities::query(Note::class)->with('author')->projectAll(NoteView::class, $db);
    Entities::query(Note::class)->whereHas('repl')->fetchAll($db);
    Entities::patch(Note::class, 1, ['pinned' => true, 'title' => 'x'], $writer);
    Entities::patch(Note::class, 1, ['body' => 5], $writer);
    Entities::query(Note::class)->projectAll(NoteCard::class, $db);
    Entities::project(Entities::get(Note::class, 1, $db), NoteCard::class);
    Entities::project(Entities::get(Note::class, 1, $db), ReplyView::class);
}

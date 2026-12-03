<?php

namespace KLXM\WorkVersion;

use rex;
use rex_addon;
use rex_article;
use rex_article_cache;
use rex_article_slice_history;
use rex_extension;
use rex_extension_point_art_content_updated;
use rex_logger;
use rex_plugin;
use rex_sql;
use rex_user;
use Throwable;

/**
 * Arbeitsversion eines Artikels auf Grundlage des Core-Plugins structure/version (Revision 1 der Blöcke).
 *
 * - Die Arbeitsversion ist nie leer: Fehlt sie, wird Live geholt.
 * - „Offen“ ist sie erst, wenn sich der Inhalt vom geholten Stand unterscheidet.
 * - Beim Holen und Veröffentlichen bleiben Block-Ids, Benutzer und Datum der Blöcke erhalten.
 */
final class WorkVersion
{
    public const LIVE = 0;
    public const WORK = 1;

    private const BACKUP_DAYS = 90;
    /** Unberührte Kopien werden nach einem Tag entfernt */
    private const CLEAN_HOURS = 24;

    private function __construct(
        public readonly int $articleId,
        public readonly int $clangId,
    ) {}

    public static function get(int $articleId, int $clangId): self
    {
        return new self($articleId, $clangId);
    }

    /** Wird der Artikel direkt live bearbeitet? (Einstellung: Kategorien ohne Arbeitsversion) */
    public static function isExcluded(int $articleId): bool
    {
        $ids = array_filter(array_map('intval', (array) rex_addon::get('workversion')->getConfig('exclude', [])));
        $article = rex_article::get($articleId);
        if ([] === $ids || null === $article) {
            return false;
        }
        $path = array_map('intval', array_filter(explode('|', $article->getPath())));
        $path[] = $articleId;

        return [] !== array_intersect($ids, $path);
    }

    /** Arbeitsversion bereitstellen: leer oder unberührt und veraltet -> Live holen */
    public function prepare(): void
    {
        $this->locked(function (): void {
            $work = $this->slices(self::WORK);
            $live = $this->slices(self::LIVE);
            $meta = $this->meta();
            $liveHash = self::hash($live);

            if ([] === $work) {
                // leer – auch dann Live holen, wenn jemand alle Blöcke gelöscht hat
                if ([] === $live) {
                    $this->dropMeta();
                    return;
                }
                $this->sync(self::LIVE, self::WORK);
                $this->saveMeta($liveHash, $liveHash);
                return;
            }
            if (null === $meta) {
                // Arbeitsversion aus der Zeit vor dem AddOn
                $hash = self::hash($work);
                $last = self::lastEdit($work);
                $this->saveMeta($liveHash, $hash, $last['user'], $last['date']);
                return;
            }
            if (self::hash($work) === $meta['base_hash'] && $liveHash !== $meta['base_hash']) {
                $this->sync(self::LIVE, self::WORK);
                $this->saveMeta($liveHash, $liveHash);
            }
        });
    }

    /** Gibt es unveröffentlichte Änderungen? */
    public function isOpen(): bool
    {
        $meta = $this->meta();
        $work = $this->slices(self::WORK);

        return [] !== $work && self::hash($work) !== (null === $meta ? self::hash($this->slices(self::LIVE)) : $meta['base_hash']);
    }

    /** Nach einer Änderung: wer hat zuletzt daran gearbeitet? */
    public function touch(): void
    {
        $meta = $this->meta();
        if (null === $meta) {
            return;
        }
        $hash = self::hash($this->slices(self::WORK));
        if ($hash !== $meta['hash']) {
            $this->saveMeta($meta['base_hash'], $hash, rex::getUser()?->getLogin() ?? '', date('Y-m-d H:i:s'));
        }
    }

    /** @return array{user: string, date: string} zuletzt an der Arbeitsversion */
    public function lastWork(): array
    {
        $meta = $this->meta();
        if (null !== $meta && '' !== $meta['user']) {
            return ['user' => $meta['user'], 'date' => $meta['date']];
        }

        return self::lastEdit($this->slices(self::WORK));
    }

    /** @return array{user: string, date: string} zuletzt an der Live-Version */
    public function lastLive(): array
    {
        return self::lastEdit($this->slices(self::LIVE));
    }

    public function hasLive(): bool
    {
        return [] !== $this->slices(self::LIVE);
    }

    /** Frisch aus Live: vorhandene Arbeitsversion sichern und ersetzen */
    public function fresh(string $reason): void
    {
        $this->locked(function () use ($reason): void {
            if ($this->isOpen()) {
                $this->backup($reason);
            }
            $this->sync(self::LIVE, self::WORK);
            $hash = self::hash($this->slices(self::LIVE));
            $this->saveMeta($hash, $hash);
        });
    }

    public function publish(): bool
    {
        $published = false;
        // Die History gleicht ihre Tabelle beim ersten Schnappschuss per ALTER TABLE an. ALTER beendet in MySQL/MariaDB
        // jede offene Transaktion (impliziter Commit) – deshalb vorher, außerhalb der Transaktion.
        if (rex_plugin::get('structure', 'history')->isAvailable()) {
            rex_article_slice_history::checkTables();
        }
        $this->locked(function () use (&$published): void {
            if ([] === $this->slices(self::WORK) || !$this->isOpen()) {
                return;
            }
            if (rex_plugin::get('structure', 'history')->isAvailable()) {
                rex_article_slice_history::makeSnapshot($this->articleId, $this->clangId, 'work_to_live');
            }
            $this->sync(self::WORK, self::LIVE);
            $hash = self::hash($this->slices(self::LIVE));
            // Die Arbeitsversion bleibt als unberührte Kopie stehen: Wer gerade einen Block offen hat, kann speichern
            $this->saveMeta($hash, $hash);
            $published = true;
        });

        if ($published) {
            rex_article_cache::delete($this->articleId);
            $article = rex_article::get($this->articleId, $this->clangId);
            if (null !== $article) {
                rex_extension::registerPoint(new rex_extension_point_art_content_updated($article, 'work_to_live', ''));
            }
        }

        return $published;
    }

    /** Gesicherte Arbeitsversion zurückholen */
    public static function restore(int $backupId): ?self
    {
        $row = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('workversion_backup') . ' WHERE id = ?', [$backupId])[0] ?? null;
        $slices = null === $row ? null : json_decode((string) $row['data'], true);
        if (null === $row || !is_array($slices) || null === rex_article::get((int) $row['article_id'], (int) $row['clang_id'])) {
            return null;
        }
        $version = self::get((int) $row['article_id'], (int) $row['clang_id']);
        $version->prepare();
        $version->locked(static function () use ($version, $slices, $row): void {
            if ($version->isOpen()) {
                $version->backup('replaced');
            }
            $live = array_column($version->slices(self::LIVE), null, 'id');
            foreach ($version->slices(self::WORK) as $slice) {
                self::deleteSlice((int) $slice['id']);
            }
            foreach ($slices as $slice) {
                $liveId = (int) ($slice['_live_id'] ?? 0);
                unset($slice['_live_id']);
                $id = $version->insertSlice($slice, self::WORK);
                if (isset($live[$liveId])) {
                    self::link($id, $liveId);
                }
            }
            $version->saveMeta(self::hash($live), self::hash($version->slices(self::WORK)), (string) $row['author'], (string) $row['author_date']);
        });

        return $version;
    }

    /** Block der Arbeitsversion zu einem Live-Block */
    public function workSliceFor(int $liveId): ?int
    {
        $id = rex_sql::factory()->getArray(
            'SELECT m.work_id FROM ' . rex::getTable('workversion_slice') . ' m JOIN ' . rex::getTable('article_slice') . ' s ON s.id = m.work_id AND s.revision = 1 WHERE m.live_id = ? AND s.article_id = ? AND s.clang_id = ?',
            [$liveId, $this->articleId, $this->clangId],
        )[0]['work_id'] ?? null;

        return null === $id ? null : (int) $id;
    }

    /**
     * Id, unter der ein Block live steht – für Anker und Links, die auch nach dem Veröffentlichen gelten sollen.
     * Live-Blöcke behalten ihre Id, Blöcke der Arbeitsversion bekommen die ihres Live-Blocks;
     * null: neuer Block, der erst beim Veröffentlichen eine Live-Id bekommt.
     */
    public static function liveSliceId(int $sliceId): ?int
    {
        $row = rex_sql::factory()->getArray(
            'SELECT s.revision, m.live_id FROM ' . rex::getTable('article_slice') . ' s LEFT JOIN ' . rex::getTable('workversion_slice') . ' m ON m.work_id = s.id WHERE s.id = ?',
            [$sliceId],
        )[0] ?? null;
        if (null === $row || self::WORK !== (int) $row['revision']) {
            return $sliceId;
        }

        return null === $row['live_id'] ? null : (int) $row['live_id'];
    }

    /**
     * Alle offenen Arbeitsversionen, die der Benutzer sehen darf.
     *
     * @return list<array{article_id: int, clang_id: int, category_id: int, path: list<int>, user: string, date: string}>
     */
    public static function open(rex_user $user): array
    {
        $open = [];
        foreach (rex_sql::factory()->getArray('SELECT DISTINCT article_id, clang_id FROM ' . rex::getTable('article_slice') . ' WHERE revision = 1') as $row) {
            $article = rex_article::get((int) $row['article_id'], (int) $row['clang_id']);
            if (null === $article || !$user->getComplexPerm('clang')->hasPerm($article->getClangId()) || !$user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId()) || self::isExcluded($article->getId())) {
                continue;
            }
            $version = self::get($article->getId(), $article->getClangId());
            if (!$version->isOpen()) {
                continue;
            }
            $path = array_filter(array_map('intval', explode('|', $article->getPath())));
            if ($article->isStartArticle()) {
                $path[] = $article->getId();
            }
            $path = array_values(array_unique($path));
            $open[] = ['article_id' => $article->getId(), 'clang_id' => $article->getClangId(), 'category_id' => $article->getCategoryId(), 'path' => $path] + $version->lastWork();
        }
        usort($open, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']));

        return $open;
    }

    /** Unberührte Kopien und alte Sicherungen entfernen */
    public static function cleanup(): void
    {
        foreach (rex_sql::factory()->getArray('SELECT article_id, clang_id FROM ' . rex::getTable('workversion') . ' WHERE hash = base_hash AND date < ? LIMIT 50', [date('Y-m-d H:i:s', time() - self::CLEAN_HOURS * 3600)]) as $row) {
            $version = self::get((int) $row['article_id'], (int) $row['clang_id']);
            $version->locked(static function () use ($version): void {
                if ($version->isOpen()) {
                    return;
                }
                foreach ($version->slices(self::WORK) as $slice) {
                    self::deleteSlice((int) $slice['id']);
                }
                $version->dropMeta();
            });
        }
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('workversion_backup') . ' WHERE date < ?', [date('Y-m-d H:i:s', time() - self::BACKUP_DAYS * 86400)]);
    }

    public static function articleDeleted(int $articleId): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('workversion') . ' WHERE article_id = ?', [$articleId]);
        rex_sql::factory()->setQuery('DELETE m FROM ' . rex::getTable('workversion_slice') . ' m LEFT JOIN ' . rex::getTable('article_slice') . ' s ON s.id = m.work_id WHERE s.id IS NULL');
    }

    public static function userName(string $login): string
    {
        if ('' === $login) {
            return '–';
        }
        static $names = [];
        if (!isset($names[$login])) {
            $name = rex_sql::factory()->getArray('SELECT name FROM ' . rex::getTable('user') . ' WHERE login = ?', [$login])[0]['name'] ?? '';
            $names[$login] = '' !== trim((string) $name) ? (string) $name : $login;
        }

        return $names[$login];
    }

    /** @return list<array<string, mixed>> */
    public function slices(int $revision): array
    {
        return rex_sql::factory()->getArray(
            'SELECT * FROM ' . rex::getTable('article_slice') . ' WHERE article_id = ? AND clang_id = ? AND revision = ? ORDER BY ctype_id, priority, id',
            [$this->articleId, $this->clangId, $revision],
        );
    }

    /** Stand einer Version ohne Ids, Benutzer und Datum */
    private static function hash(array $slices): string
    {
        $data = [];
        foreach ($slices as $slice) {
            foreach (['id', 'revision', 'article_id', 'clang_id', 'priority', 'createdate', 'createuser', 'updatedate', 'updateuser'] as $key) {
                unset($slice[$key]);
            }
            $data[] = array_map(static fn ($value): string => (string) $value, $slice);
        }

        return md5((string) json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** @return array{user: string, date: string} */
    private static function lastEdit(array $slices): array
    {
        $last = ['user' => '', 'date' => ''];
        foreach ($slices as $slice) {
            if ((string) $slice['updatedate'] > $last['date']) {
                $last = ['user' => (string) $slice['updateuser'], 'date' => (string) $slice['updatedate']];
            }
        }

        return $last;
    }

    /** Version abgleichen: bekannte Blöcke aktualisieren, neue anlegen, fehlende löschen */
    private function sync(int $from, int $to): void
    {
        $source = $this->slices($from);
        $target = array_column($this->slices($to), null, 'id');
        $map = $this->map(self::WORK === $from);
        $used = [];

        foreach ($source as $slice) {
            $sourceId = (int) $slice['id'];
            $targetId = $map[$sourceId] ?? 0;
            if (isset($target[$targetId]) && !isset($used[$targetId])) {
                unset($slice['id'], $slice['revision']);
                $sql = rex_sql::factory()->setTable(rex::getTable('article_slice'))->setWhere(['id' => $targetId]);
                foreach ($slice as $column => $value) {
                    $sql->setValue($column, $value);
                }
                $sql->update();
            } else {
                $targetId = $this->insertSlice($slice, $to);
                self::WORK === $from ? self::link($sourceId, $targetId) : self::link($targetId, $sourceId);
            }
            $used[$targetId] = true;
        }
        foreach (array_keys($target) as $id) {
            if (!isset($used[$id])) {
                self::deleteSlice((int) $id);
            }
        }
        rex_article_cache::delete($this->articleId);
    }

    /** @return array<int, int> Id in der Quelle => Id im Ziel */
    private function map(bool $fromWork): array
    {
        $map = [];
        foreach (rex_sql::factory()->getArray(
            'SELECT m.work_id, m.live_id FROM ' . rex::getTable('workversion_slice') . ' m JOIN ' . rex::getTable('article_slice') . ' s ON s.id = m.work_id AND s.revision = 1 WHERE s.article_id = ? AND s.clang_id = ?',
            [$this->articleId, $this->clangId],
        ) as $row) {
            $fromWork ? $map[(int) $row['work_id']] = (int) $row['live_id'] : $map[(int) $row['live_id']] = (int) $row['work_id'];
        }

        return $map;
    }

    private static function link(int $workId, int $liveId): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('workversion_slice') . ' WHERE live_id = ?', [$liveId]);
        rex_sql::factory()->setTable(rex::getTable('workversion_slice'))->setValues(['work_id' => $workId, 'live_id' => $liveId])->replace();
    }

    private function insertSlice(array $slice, int $revision): int
    {
        unset($slice['id']);
        $sql = rex_sql::factory()->setTable(rex::getTable('article_slice'));
        foreach ($slice as $column => $value) {
            $sql->setValue($column, $value);
        }
        $sql->setValue('article_id', $this->articleId)->setValue('clang_id', $this->clangId)->setValue('revision', $revision)->insert();

        return (int) $sql->getLastId();
    }

    private static function deleteSlice(int $id): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('article_slice') . ' WHERE id = ?', [$id]);
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('workversion_slice') . ' WHERE work_id = ? OR live_id = ?', [$id, $id]);
    }

    private function backup(string $reason): void
    {
        $map = $this->map(true);
        $slices = [];
        foreach ($this->slices(self::WORK) as $slice) {
            $slices[] = $slice + ['_live_id' => $map[(int) $slice['id']] ?? 0];
        }
        $last = $this->lastWork();
        rex_sql::factory()->setTable(rex::getTable('workversion_backup'))->setValues([
            'article_id' => $this->articleId,
            'clang_id' => $this->clangId,
            'reason' => $reason,
            'author' => $last['user'],
            'author_date' => '' !== $last['date'] ? $last['date'] : null,
            'user' => rex::getUser()?->getLogin() ?? '',
            'date' => date('Y-m-d H:i:s'),
            'data' => json_encode($slices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ])->insert();
    }

    /** @return array{base_hash: string, hash: string, user: string, date: string}|null */
    private function meta(): ?array
    {
        return rex_sql::factory()->getArray('SELECT base_hash, hash, user, date FROM ' . rex::getTable('workversion') . ' WHERE article_id = ? AND clang_id = ?', [$this->articleId, $this->clangId])[0] ?? null;
    }

    private function saveMeta(string $baseHash, string $hash, string $user = '', string $date = ''): void
    {
        rex_sql::factory()->setTable(rex::getTable('workversion'))->setValues([
            'article_id' => $this->articleId, 'clang_id' => $this->clangId, 'base_hash' => $baseHash, 'hash' => $hash,
            'user' => $user, 'date' => '' !== $date ? $date : date('Y-m-d H:i:s'),
        ])->insertOrUpdate();
    }

    private function dropMeta(): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('workversion') . ' WHERE article_id = ? AND clang_id = ?', [$this->articleId, $this->clangId]);
    }

    /**
     * Wie rex_sql::transactional(), aber robust gegen einen impliziten Commit mittendrin (DDL wie ALTER/CREATE/TRUNCATE
     * aus einem anderen AddOn): Ist die Transaktion schon beendet, wird nicht mehr committet oder zurückgerollt – sonst
     * verdeckt „There is no active transaction“ den eigentlichen Ablauf bzw. Fehler.
     */
    private static function transaction(rex_sql $sql, callable $callback): void
    {
        $outer = $sql->inTransaction();
        if (!$outer) {
            $sql->beginTransaction();
        }
        try {
            $callback();
            if (!$outer) {
                if ($sql->inTransaction()) {
                    $sql->commit();
                } else {
                    rex_logger::factory()->log('warning', 'Arbeitsversion: Transaktion wurde vorzeitig beendet (impliziter Commit, z. B. ALTER TABLE eines anderen AddOns) – Änderungen sind trotzdem gespeichert.');
                }
            }
        } catch (Throwable $e) {
            if (!$outer && $sql->inTransaction()) {
                $sql->rollBack();
            }
            throw $e;
        }
    }

    /** Zwei gleichzeitige Aufrufe dürfen die Blöcke nicht doppelt anlegen; bei Fehlern bleibt alles beim Alten */
    private function locked(callable $callback): void
    {
        $name = 'workversion_' . $this->articleId . '_' . $this->clangId;
        $sql = rex_sql::factory();
        if (1 !== (int) ($sql->getArray('SELECT GET_LOCK(?, 10) l', [$name])[0]['l'] ?? 0)) {
            return;
        }
        try {
            self::transaction($sql, $callback);
        } finally {
            $sql->getArray('SELECT RELEASE_LOCK(?) l', [$name]);
        }
    }
}

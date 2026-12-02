<?php

declare(strict_types=1);

namespace SuiteCrmCore\Seed;

/**
 * What a seeder uses to write its records: stable ids, create-or-update, and
 * the register of the records written (table seed_records), which
 * unseed.php reads to remove the demo data, and only it.
 */
final class SeedContext
{
    /** Register of the records the seeders created: unseed.php removes these. */
    public const REGISTER = 'seed_records';

    private int $saved = 0;

    /** @var array<string, int>|null Probability of each sales stage, read once. */
    private static ?array $probabilities = null;

    /**
     * Probability SuiteCRM gives a sales stage (sales_probability_dom, the
     * value it fills in when a user picks the stage): read from SuiteCRM, so
     * that the seeded opportunities follow its settings.
     */
    public static function probability(string $stage): int
    {
        if (self::$probabilities === null) {
            /** @var mixed $sugarConfig */
            $sugarConfig = $GLOBALS['sugar_config'] ?? [];
            $language = is_array($sugarConfig) && is_string($sugarConfig['default_language'] ?? null)
                ? $sugarConfig['default_language'] : 'en_us';
            $list = \return_app_list_strings_language($language)['sales_probability_dom'] ?? null;
            self::$probabilities = [];
            foreach (is_array($list) ? $list : [] as $key => $value) {
                if (is_numeric($value)) {
                    self::$probabilities[(string) $key] = (int) $value;
                }
            }
        }

        return self::$probabilities[$stage]
            ?? throw new \RuntimeException("seed : pas de probabilité pour l'étape « {$stage} » (sales_probability_dom)");
    }

    /**
     * Id of a seeded record, the same on every run: from the module and a key
     * chosen by the seeder (e.g. "Accounts", "durand-btp"). A UUID (version 5
     * layout), as SuiteCRM ids are.
     */
    public static function id(string $module, string $key): string
    {
        $hash = sha1('suitecrm-core/seed/' . $module . '/' . $key);

        return sprintf(
            '%s-%s-5%s-%x%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            8 | (hexdec($hash[16]) & 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }

    /**
     * Creates the record of this key, or updates it if it is already there.
     * Fields use the database formats: dates "Y-m-d", amounts without
     * separators, dropdown keys (not their labels). Assigned to the
     * administrator unless assigned_user_id is given.
     *
     * @param array<string, string|int|null> $fields
     *
     * @return string Id of the record
     */
    public function upsert(string $module, string $key, array $fields): string
    {
        $id = self::id($module, $key);

        // A record unseed.php removed is only marked deleted (SuiteCRM keeps
        // it): brought back here, in its table, since save() never writes
        // that mark, and inserting the same id again is refused.
        $empty = \BeanFactory::newBean($module);
        if ($empty instanceof \SugarBean && $empty->table_name !== '') {
            $db = \DBManagerFactory::getInstance();
            $db->query(sprintf(
                'UPDATE %s SET deleted = 0 WHERE id = %s AND deleted = 1',
                $empty->table_name,
                $db->quoted($id),
            ));
        }

        $bean = \BeanFactory::getBean($module, $id);
        if (!$bean instanceof \SugarBean || empty($bean->id)) {
            $bean = \BeanFactory::newBean($module);
            if (!$bean instanceof \SugarBean) {
                throw new \RuntimeException("seed : module inconnu « {$module} »");
            }
            $bean->new_with_id = true;
            $bean->id = $id;
        }

        $fields += ['assigned_user_id' => '1'];
        foreach ($fields as $field => $value) {
            $bean->{$field} = $value;
        }
        $bean->save();
        ++$this->saved;
        self::register($module, $id);

        return $id;
    }

    /**
     * Creates the register of the seeded records, if it is not there yet.
     * Outside SuiteCRM's own tables: a repair leaves it alone.
     */
    public static function createRegister(): void
    {
        \DBManagerFactory::getInstance()->query(
            'CREATE TABLE IF NOT EXISTS ' . self::REGISTER . ' ('
            . 'module VARCHAR(100) NOT NULL, '
            . 'record_id CHAR(36) NOT NULL, '
            . 'seeded_at DATETIME NOT NULL, '
            . 'PRIMARY KEY (module, record_id))',
        );
    }

    /** Notes a record in the register (once, whatever the runs). */
    private static function register(string $module, string $id): void
    {
        $db = \DBManagerFactory::getInstance();
        $db->query(sprintf(
            'INSERT IGNORE INTO %s (module, record_id, seeded_at) VALUES (%s, %s, UTC_TIMESTAMP())',
            self::REGISTER,
            $db->quoted($module),
            $db->quoted($id),
        ));
    }

    /**
     * Updates fields of a record that is already there, whoever wrote it (a
     * seeder that completes the records of another, e.g. an extension's
     * fields on the accounts). Same formats as upsert().
     *
     * @param array<string, string|int|null> $fields
     */
    public function update(\SugarBean $bean, array $fields): void
    {
        foreach ($fields as $field => $value) {
            $bean->{$field} = $value;
        }
        $bean->save();
        ++$this->saved;
    }

    /** Records written since the start of the run. */
    public function saved(): int
    {
        return $this->saved;
    }
}

# Translations

Every installed language is built from layers. For a locale `xx-XX`, later layers win:

1. `en-US` (`game/include/resources/Translation/en-US.php`): defines every key and is the fallback.
2. The hand catalogue `Translation/xx-XX.php`, if the locale has one (today ar-AE, el-GR and fa-IR do).
3. The generated overlay `Translation/generated/xx-XX.php`, imported from the client bundles in `assets/i18n/reference/` and from route captures, and maintained by hand. Each line ends in a comment naming its source (`// bundle:...` or `// page:...`).

The generated overlay is the source of truth for the strings it holds. `tools/translations.php` lets an operator export a locale's catalogue, edit it in a spreadsheet or a translation editor, and import the result into the **hand catalogue**, with checks, without ever touching generated text.

## Export

```sh
docker compose exec -u www-data php php tools/translations.php export de-DE --out=/tmp/de-DE.csv   # or --format=po / --out=x.po
docker compose exec -u www-data php php tools/translations.php status de-DE
```

One row per en-US string, for any installed locale (`en-US` itself works as a template); add `--bom` for a CSV Excel opens as UTF-8. The row's `value` column is the only column to edit (in PO, the `msgstr`); the importer refuses a row whose English text changed since export. `status` counts strings by source (`hand`, `missing`, `bundle`, `capture`, `computed`, `list`).

## Import

```sh
docker compose exec -u www-data php php tools/translations.php import de-DE /tmp/de-DE.csv            # plan only
docker compose exec -u www-data php php tools/translations.php import de-DE /tmp/de-DE.csv --apply
```

Without `--apply` it only prints the plan. Only rows whose `value` differs are looked at, an empty value never deletes anything, and `en-US` cannot be imported. Each row ends up as one of:

- **ACCEPT**: a `hand` or `missing` row with a changed value whose placeholders match the English text.
- **SKIPPED**: an edited `bundle` or `capture` row. It is never written: the generated entry would win at runtime anyway, and a regeneration would restore it. Change the generated overlay itself instead.
- **REJECTED**: a `computed` or `list` row, an unknown path, an English text that changed since the export, or placeholders that do not match.

Placeholders must match the English text: the same `%s`/`%d` in the same number (positional `%1$s` forms number each once) and the same `{name}`/`[TOKEN]` placeholders, per the one file `Translation/placeholders.regex`. Exit status is 0 unless the file cannot be read or written (2); `--strict` makes any skipped or rejected row exit 1.

### Where it writes

`--apply` writes `Translation/<locale>.php` through the PHP tokenizer: an existing plain string is replaced in place, a new key is added to one managed block before the final `return $Definition;`, and the file is replaced atomically, re-parsed and read back. A locale with no hand catalogue needs `--create-hand-file`. The tool writes into the source tree, so run it in a writable checkout (the dev compose layer), not in a published image.

### Hand and generated values

Hand values interact with the generated overlay, which is read after the hand catalogue: a hand value **equal** to the generated one shows the same text; a hand value that **differs** from a generated entry is not used (which is why the importer skips such rows); keys the overlay does not hold keep showing the hand value. Locale caches follow file modification times, so a changed catalogue shows up without a restart.

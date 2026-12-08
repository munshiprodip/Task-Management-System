import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { extractWordAtCaret } from '../../resources/js/components/bangla-phonetic.js';

function loadAvroBuilder() {
    const dir = path.resolve('public/avro');
    const imports = {
        gi: {
            Gio: {
                File: {
                    new_for_path: () => ({
                        load_contents: () => [false],
                        replace_contents: () => {},
                        query_exists: () => false,
                    }),
                },
            },
            GLib: { get_home_dir: () => '' },
        },
    };

    const loadMod = (file, exp) => {
        const src = fs.readFileSync(path.join(dir, file), 'utf8');
        const fn = new Function(
            'imports',
            'print',
            'printerr',
            `${src}\n;return (typeof ${exp} !== "undefined") ? ${exp} : undefined;`
        );
        return fn(imports, () => {}, () => {});
    };

    imports.utf8 = { utf8Decode: (s) => s };
    imports.levenshtein = { levenshtein: loadMod('levenshtein.js', 'levenshtein') };
    imports.avrolib = { OmicronLab: loadMod('avrolib.js', 'OmicronLab') };
    const tables = loadMod('avrodict.js', 'tables');
    imports.avrodict = { tables, db: { tables } };
    imports.autocorrect = { db: loadMod('autocorrect.js', 'db') };
    imports.suffixdict = { db: loadMod('suffixdict.js', 'db') };
    imports.avroregexlib = { AvroRegex: loadMod('avroregexlib.js', 'AvroRegex') };
    imports.dbsearch = { DBSearch: loadMod('dbsearch.js', 'DBSearch') };

    const SuggestionBuilder = loadMod('suggestionbuilder.js', 'SuggestionBuilder');
    return new SuggestionBuilder();
}

test('OmicronLab Avro engine produces expected Bangla phonetic candidates', () => {
    const builder = loadAvroBuilder();

    const expected = {
        amar: 'আমার',
        sonar: 'সোনার',
        bangladesh: 'বাংলাদেশ',
        somossa: 'সমস্যা',
        kompiutar: 'কম্পিউটার',
        kaj: 'কাজ',
        korche: 'করছে',
        na: 'না',
        somadhan: 'সমাধান',
        kora: 'করা',
        hoyeche: 'হয়েছে',
    };

    for (const [roman, bangla] of Object.entries(expected)) {
        const result = builder.suggest(roman);
        const words = result?.words || [];
        assert.ok(words.includes(bangla), `Expected "${roman}" suggestions [${words.join(', ')}] to include "${bangla}"`);
    }
});

test('extractWordAtCaret handles end-of-text, mid-sentence, punctuation, and selection', () => {
    assert.deepEqual(extractWordAtCaret('amar', 4, 4), { word: 'amar', start: 0, end: 4 });
    assert.deepEqual(extractWordAtCaret('আমার somossa ache', 12, 12), { word: 'somossa', start: 5, end: 12 });
    assert.equal(extractWordAtCaret('আমার ', 5, 5), null);
    assert.equal(extractWordAtCaret('আমার.', 5, 5), null);
    assert.equal(extractWordAtCaret('amar', 1, 4), null);
});

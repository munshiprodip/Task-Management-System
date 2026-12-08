import { loadAvro } from '@msishamim/avro';

let avroPromise = null;
let avroInstance = null;

/**
 * Lazily load the offline OmicronLab Avro phonetic engine and dictionary from /avro/.
 * Zero external network calls or jQuery dependencies.
 */
export function ensurePhoneticReady() {
    if (avroInstance) {
        return Promise.resolve(avroInstance);
    }

    if (!avroPromise) {
        avroPromise = loadAvro({ basePath: '/avro/' })
            .then((instance) => {
                avroInstance = instance;
                return instance;
            })
            .catch((err) => {
                avroPromise = null;
                throw err;
            });
    }

    return avroPromise;
}

/**
 * Return up to `maxCandidates` unique Bangla candidates for a Romanized word,
 * always keeping the original Romanized word as an option at the end.
 */
export async function getBanglaSuggestions(word, maxCandidates = 7) {
    if (!word || typeof word !== 'string') {
        return [];
    }

    const avro = await ensurePhoneticReady();
    const raw = avro.suggest(word) || [];
    const parsed = avro.parse(word);

    const seen = new Set();
    const list = [];

    for (const item of raw) {
        if (typeof item === 'string' && item.length > 0 && !seen.has(item)) {
            seen.add(item);
            list.push(item);
            if (list.length >= Math.max(1, maxCandidates - 1)) {
                break;
            }
        }
    }

    if (list.length === 0 && parsed && !seen.has(parsed)) {
        seen.add(parsed);
        list.push(parsed);
    }

    if (!seen.has(word)) {
        list.push(word);
    }

    return list;
}

/**
 * Persist user's selected candidate for adaptive suggestion ranking.
 */
export function commitBanglaSuggestion(word, chosen) {
    if (!avroInstance || !word || !chosen || word === chosen) {
        return;
    }

    try {
        avroInstance.commit(word, chosen);
    } catch {
        // Ignore storage errors in restricted browsing modes
    }
}

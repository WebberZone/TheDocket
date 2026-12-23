import test from 'node:test';
import assert from 'node:assert/strict';
import { chunk, offeredVoices, pickVoice, readPieces, Speaker } from '../../resources/js/listen.js';

const voice = (name, lang, extra = {}) => ({ name, lang, voiceURI: name, localService: true, default: false, ...extra });

function fakeSpeaker(pieces) {
    const spoken = [];
    const places = [];
    let stopped = 0;
    const synth = { speak: (utterance) => spoken.push(utterance), cancel: () => {} };
    class Utterance {
        constructor(text) {
            this.text = text;
        }
    }
    const speaker = new Speaker(synth, Utterance, { onPlace: (place) => places.push(place), onStop: () => { stopped += 1; } });
    speaker.pieces = pieces;

    return { speaker, spoken, places, stopped: () => stopped };
}

test('text is split at sentences and long runs between words', () => {
    assert.deepEqual(chunk('One. Two.  Three.', 10), ['One. Two.', 'Three.']);
    assert.deepEqual(chunk('alpha beta gamma delta', 11), ['alpha beta', 'gamma delta']);
    assert.deepEqual(chunk('Version 3.5 is out.', 200), ['Version 3.5 is out.']);
    assert.deepEqual(chunk('   '), []);
});

test('device voices come first and only they are chosen unasked', () => {
    const voices = [voice('French', 'fr-FR'), voice('Remote', 'en-GB', { localService: false, default: true }), voice('English', 'en-GB')];
    const names = (list) => list.map((v) => v.name);

    assert.deepEqual(names(offeredVoices(voices, 'en')), ['English', 'French']);
    const all = offeredVoices(voices, 'en', true);
    assert.deepEqual(names(all), ['English', 'French', 'Remote']);
    assert.equal(pickVoice(all, 'en', '').name, 'English');
    assert.equal(pickVoice(all, 'en', 'Remote').name, 'Remote');
    // Where online voices are not offered, a saved one falls back.
    assert.equal(pickVoice(offeredVoices(voices, 'en'), 'en', 'Remote').name, 'English');
    assert.equal(pickVoice(offeredVoices(voices, 'de'), 'de', 'French').name, 'French');
    assert.equal(pickVoice([voices[1]], 'en', ''), null);
});

test('pieces are spoken in order and the place returns to the start', () => {
    const { speaker, spoken, stopped } = fakeSpeaker(['a', 'b']);
    speaker.play();
    spoken[0].onend();
    assert.equal(spoken[1].text, 'b');
    spoken[1].onend();
    assert.equal(speaker.place, 0);
    assert.equal(speaker.playing, false);
    assert.equal(stopped(), 1);
});

test('pausing keeps the place and a canceled piece does not advance it', () => {
    const { speaker, spoken } = fakeSpeaker(['a', 'b', 'c']);
    speaker.play();
    spoken[0].onend();
    speaker.pause();
    spoken[1].onend();
    assert.equal(speaker.place, 1);
    speaker.play();
    assert.equal(spoken.at(-1).text, 'b');
});

test('a change of speed restarts the current piece', () => {
    const { speaker, spoken } = fakeSpeaker(['a']);
    speaker.play();
    speaker.rate = 2;
    speaker.restart();
    assert.equal(spoken.at(-1).rate, 2);
});

test('a line break separates the text either side of it', () => {
    const block = {};
    const parentElement = { closest: () => block };
    const text = (textContent) => ({ nodeType: 3, textContent, parentElement });
    const nodes = [text('First\nline'), { nodeType: 1, nodeName: 'BR' }, text('Second line')];
    globalThis.document = {
        createTreeWalker: (root, whatToShow) => {
            // As in the DOM, a node type not asked for is never visited.
            const shown = nodes.filter((node) => whatToShow & (1 << (node.nodeType - 1)));
            let index = -1;

            return {
                nextNode() {
                    index += 1;
                    this.currentNode = shown[index];

                    return index < shown.length;
                },
            };
        },
    };

    assert.deepEqual(readPieces([{ contains: () => true }]).map((piece) => piece.text), ['First line', 'Second line']);
    delete globalThis.document;
});

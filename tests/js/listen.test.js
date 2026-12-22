import test from 'node:test';
import assert from 'node:assert/strict';
import { chunk, localVoices, pickVoice, readPieces, Speaker } from '../../resources/js/listen.js';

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

test('only on-device voices are offered, the article language first', () => {
    const voices = [voice('French', 'fr-FR'), voice('Remote', 'en-GB', { localService: false }), voice('English', 'en-GB')];

    assert.deepEqual(localVoices(voices, 'en').map((v) => v.name), ['English', 'French']);
    assert.equal(pickVoice(localVoices(voices, 'en'), 'en', 'French').name, 'English');
    assert.equal(pickVoice(localVoices(voices, 'de'), 'de', 'French').name, 'French');
    assert.equal(pickVoice([], 'en', ''), null);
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

test('pausing keeps the place and a cancelled piece does not advance it', () => {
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

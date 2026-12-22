import test from 'node:test';
import assert from 'node:assert/strict';
import { describe, failureMessage, locate } from '../../resources/js/highlights.js';

const article = 'The cat sat on the mat.  Later,\nthe dog sat on the rug. The end.';

function highlight(text, quote, nth = 0) {
    let start = text.indexOf(quote);
    for (let i = 0; i < nth; i += 1) {
        start = text.indexOf(quote, start + 1);
    }

    return describe(text, start, start + quote.length);
}

const found = (text, passage) => {
    const range = locate(text, passage);

    return range === null ? null : text.slice(range.start, range.end);
};

test('a quote is found again, whatever the white space', () => {
    const passage = highlight(article, 'Later,\nthe dog');
    assert.equal(passage.quote, 'Later, the dog');
    assert.equal(found(article, passage), 'Later,\nthe dog');
});

test('a repeated phrase is told apart by the text around it', () => {
    const passage = highlight(article, 'sat on the', 1);
    const range = locate(article, passage);
    assert.equal(range.start, article.lastIndexOf('sat on the'));
});

test('moved text is still found', () => {
    const passage = highlight(article, 'the dog sat');
    assert.equal(found('A new introduction. ' + article, passage), 'the dog sat');
});

test('removed or ambiguous text is not marked', () => {
    const passage = highlight(article, 'the dog sat');
    assert.equal(locate('The cat sat on the mat.', passage), null);
    assert.equal(locate('one two one two', { quote: 'two', prefix: 'xx', suffix: 'yy' }), null);
    assert.equal(locate('abc. same words. abc. same words.', { quote: 'same', prefix: 'abc. ', suffix: ' words.' }), null);
});

test('a selection of only white space is nothing', () => {
    assert.equal(describe(article, 23, 25), null);
});

test('the context never ends in half a character, on either side', () => {
    // 64 code units before and after would each cut an emoji in two.
    const text = `\u{1F600}${'a'.repeat(63)}QUOTE${'b'.repeat(63)}\u{1F600}`;
    const passage = highlight(text, 'QUOTE');

    assert.equal(passage.prefix, 'a'.repeat(63));
    assert.equal(passage.suffix, 'b'.repeat(63));
    assert.ok(passage.prefix.isWellFormed() && passage.suffix.isWellFormed());
    assert.equal(found(text, passage), 'QUOTE');
});

test('only a refused highlight shows the server\u2019s message', () => {
    const friendly = 'The highlight could not be saved. Check your connection and try again.';

    assert.equal(failureMessage(422, 'This article is full.'), 'This article is full.');
    assert.equal(failureMessage(0, ''), friendly);
    assert.equal(failureMessage(419, 'CSRF token mismatch.'), friendly);
    assert.equal(failureMessage(500, 'Server Error'), friendly);
});

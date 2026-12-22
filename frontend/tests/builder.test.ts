import {readFileSync} from 'node:fs';
import {describe, expect, it, vi} from 'vitest';
import {createBuilderClient, isConflict} from '../src/builder/client';
import {htmlToText, parseTypes, textToHtml} from '../src/builder/content';
import {
    addPage, createQuestion, duplicateQuestion, insertQuestion, movePage, moveQuestion, namesInRule, nextKey, nextPartKey,
    partsOf, questionsOf, removePage, removeQuestion, renameKey, shiftQuestion, switchColumn, switchType, takenKeys, TYPES,
    updateQuestion, withOptions, type Used,
} from '../src/builder/edit';
import {readFormula, writeFormula} from '../src/builder/formulas';
import {record, redo, startHistory, undo} from '../src/builder/history';
import {namesBefore, namesForFormula} from '../src/builder/names';
import {distinctProblems, placeProblems} from '../src/builder/problems';
import {toConditions, toRule, type Condition, type Operator} from '../src/builder/rules';
import {evaluate} from '../src/engine/evaluate';
import {evaluate as evaluateRule} from '../src/engine/expression';
import type {Value} from '../src/engine/values';
import type {Question, Rule, Survey} from '../src/types/schema';

const fixture = JSON.parse(readFileSync(new URL('../../tests/fixtures/survey.json', import.meta.url), 'utf8')) as Survey;
const defaults = {
    option: (number: number) => `Option ${number}`,
    row: (number: number) => `Row ${number}`, column: (number: number) => `Column ${number}`};
const text = (key: string): Question => ({key, type: 'long_text', label: key});
const survey: Survey = {
    schemaVersion: 1,
    pages: [{id: 'page_1', questions: [text('a'), text('b')]}, {id: 'page_2', questions: [text('c')]}],
};
const order = ({pages}: Survey): string[][] => pages.map(({questions}) => questions.map(({key}) => key));

describe('changes', () => {
    it('moves questions within and between pages', () => {
        expect(order(moveQuestion(survey, 'a', 'page_1', 2))).toEqual([['b', 'a'], ['c']]);
        expect(order(moveQuestion(survey, 'b', 'page_1', 0))).toEqual([['b', 'a'], ['c']]);
        expect(order(moveQuestion(survey, 'a', 'page_2', 1))).toEqual([['b'], ['c', 'a']]);
        expect(moveQuestion(survey, 'a', 'page_1', 0)).toBe(survey);
        expect(moveQuestion(survey, 'a', 'page_1', 1)).toBe(survey);
        expect(moveQuestion(survey, 'x', 'page_1', 1)).toBe(survey);
    });

    it('shifts questions one place, also across pages', () => {
        expect(order(shiftQuestion(survey, 'a', 1))).toEqual([['b', 'a'], ['c']]);
        expect(order(shiftQuestion(survey, 'b', 1))).toEqual([['a'], ['b', 'c']]);
        expect(order(shiftQuestion(survey, 'c', -1))).toEqual([['a', 'b', 'c'], []]);
        expect(shiftQuestion(survey, 'a', -1)).toBe(survey);
        expect(shiftQuestion(survey, 'c', 1)).toBe(survey);
    });

    it('adds, copies and removes', () => {
        expect(order(insertQuestion(survey, 'page_1', 1, text('x')))).toEqual([['a', 'x', 'b'], ['c']]);
        expect(order(duplicateQuestion(survey, 'a', 'x'))).toEqual([['a', 'x', 'b'], ['c']]);
        expect(order(removeQuestion(survey, 'a'))).toEqual([['b'], ['c']]);
        expect(addPage(survey).pages.map(({id}) => id)).toEqual(['page_1', 'page_2', 'page_3']);
        expect(order(movePage(survey, 'page_2', -1))).toEqual([['c'], ['a', 'b']]);
        expect(order(removePage(survey, 'page_1'))).toEqual([['c']]);
        expect(order(survey)).toEqual([['a', 'b'], ['c']]);
    });

    it('finds free keys', () => {
        expect(nextKey('q', ['q_1', 'q_3'])).toBe('q_2');
        expect(takenKeys(fixture, {old: {type: 'nps', parts: []}})).toEqual(expect.arrayContaining(['old', 'q_nps', 'source', 'level']));
        expect(nextPartKey('option', [{key: 'option_1'}], ['option_2'])).toBe('option_3');
    });

    it('keeps what fits when the type changes', () => {
        const options = [{key: 'x', label: 'X', code: 4, hasTextInput: true}, {key: 'y', label: 'Y'}];
        const logic = {visibleIf: true};
        const old: Survey = {...survey, pages: [{id: 'p', questions: [
            {key: 'a', type: 'multi_choice', label: 'Label', helpText: 'Help', required: true, logic, options, validation: {maxSelected: 1}},
            {...text('b'), label: 'You chose {{a}}'},
        ]}]};
        const first = (used: Used, type: Question['type']) => questionsOf(switchType(old, 'a', type, 'q_1', used, defaults));
        expect(first({}, 'single_choice')[0])
            .toEqual({key: 'a', type: 'single_choice', label: 'Label', helpText: 'Help', required: true, logic, options});
        expect(first({}, 'likert_matrix')[0]?.options).toEqual([{key: 'x', label: 'X', code: 4}, {key: 'y', label: 'Y'}]);
        expect(first({}, 'section_info')[0]).not.toHaveProperty('required');
        // A published question gets another key, unless it goes back to its old type.
        const used: Used = {a: {type: 'multi_choice', parts: []}};
        expect(first(used, 'nps').map(({key, label}) => [key, label])).toEqual([['q_1', 'Label'], ['b', 'You chose {{q_1}}']]);
        expect(first({a: {type: 'nps', parts: []}}, 'nps')[0]?.key).toBe('a');
    });

    it('creates questions of all types', () => {
        for (const type of TYPES) {
            expect(createQuestion(type, 'q', defaults)).toMatchObject({key: 'q', type, label: ''});
        }
    });

    it('renames a key everywhere and nothing else', () => {
        const renamed = renameKey(fixture, 'q_nps', 'recommend');
        expect(JSON.stringify(renamed)).not.toContain('q_nps');
        expect(JSON.parse(JSON.stringify(renameKey(renamed, 'recommend', 'q_nps')))).toEqual(fixture);
        const rule = {'==': [{var: 'a'}, 'x']};
        const limited: Survey = {...survey, quotas: [
            {key: 'a', label: 'a', rule, target: 5, action: 'skip_to_end'}, {key: 'all', label: 'All', target: 9, action: 'close_survey'},
        ]};
        expect(renameKey(limited, 'a', 'z').quotas).toEqual([{...limited.quotas![0], rule: {'==': [{var: 'z'}, 'x']}}, limited.quotas![1]]);
        const names: Survey = {...survey, pages: [{id: 'p', questions: [
            {...text('q'), label: '{{q}} {{ q.row }} {{q:opt}} {{qq}} {{x.q}} q'},
            {...text('r'), logic: {visibleIf: {and: [{'==': [{var: 'q.q'}, 'q']}, {'>': [{var: ['q', 0]}, 1]}]}}},
        ]}]};
        const [first, second] = questionsOf(renameKey(names, 'q', 'z'));
        expect(first?.label).toBe('{{z}} {{ z.row }} {{z:opt}} {{qq}} {{x.q}} q');
        expect(second?.logic?.visibleIf).toEqual({and: [{'==': [{var: 'z.q'}, 'q']}, {'>': [{var: ['z', 0]}, 1]}]});
        expect(namesInRule(second?.logic?.visibleIf)).toEqual(['z.q', 'z']);
    });
});

describe('history', () => {
    it('goes back and forth, and takes quick changes together', () => {
        const [one, two, three] = ['1', '2', '3'].map(label => updateQuestion(survey, 'a', {label})) as [Survey, Survey, Survey];
        let history = record(record(startHistory(survey), one, 'label', 1000), two, 'label', 1500);
        expect(history.past).toEqual([survey]);
        history = record(history, three, 'label', 5000);
        expect(undo(history).present).toBe(two);
        expect(undo(undo(history)).present).toBe(survey);
        expect(undo(undo(undo(history))).present).toBe(survey);
        expect(redo(undo(history)).present).toBe(three);
        expect(redo(history)).toBe(history);
        expect(record(undo(history), one).future).toEqual([]);
        expect(record(history, three)).toBe(history);
    });
});

describe('names', () => {
    it('only offers what comes before', () => {
        expect(namesBefore(survey, {question: 'b'}).map(({name}) => name)).toEqual(['a']);
        expect(namesBefore(survey, {page: 'page_2'}).map(({name}) => name)).toEqual(['a', 'b']);
        expect(namesBefore(survey, 'end').map(({name}) => name)).toEqual(['a', 'b', 'c']);
    });

    it('knows kinds, rows, texts of options and calculated fields', () => {
        const options = [{key: 'x', label: 'X', hasTextInput: true}];
        const rich: Survey = {
            schemaVersion: 1,
            hiddenVariables: [{key: 'h', source: 'url_param', param: 'h'}],
            calculatedFields: [{key: 'sum', formula: {'+': [{var: 'n'}, 1]}}, {key: 'word', formula: {if: [{'>': [{var: 'sum'}, 1]}, 'a']}}],
            pages: [{id: 'p', questions: [
                {key: 'c', type: 'single_choice', label: 'C', options},
                {key: 'm', type: 'likert_matrix', label: 'M', options, rows: [{key: 'r', label: 'R'}], config: {multiple: true}},
                {key: 'n', type: 'short_text', label: '', validation: {format: 'number'}},
                {key: 'i', type: 'section_info', label: 'I'},
            ]}],
        };
        expect(namesBefore(rich, 'end').map(({name, kind}) => `${name} ${kind}`))
            .toEqual(['h text', 'c choice', 'c:x text', 'm.r choices', 'n number', 'sum number', 'word text']);
        expect(namesBefore(rich, {question: 'n'}).map(({name}) => name)).not.toContain('sum');
        expect(namesForFormula(rich, 1).map(({name}) => name)).toContain('sum');
        expect(namesForFormula(rich, 0).map(({name}) => name)).not.toContain('sum');
    });
});

describe('conditions', () => {
    const operators: [Operator, string | number, Value, boolean][] = [
        ['is', 'x', 'x', true], ['is', 'x', null, false], ['isnot', 'x', 'y', true], ['less', 3, 2, true], ['less', 3, null, false],
        ['atmost', 3, 3, true], ['more', 3, 3, false], ['atleast', 3, 3, true], ['contains', 'x', ['x', 'y'], true],
        ['contains', 'x', null, false], ['containsnot', 'x', ['y'], true], ['answered', '', 0, true], ['answered', '', null, false],
        ['answered', '', ['x'], true], ['unanswered', '', null, true], ['unanswered', '', 0, false],
    ];

    it.each(operators)('%s %s with %j is %s', (operator, value, answer, expected) => {
        const condition: Condition = {name: 'q', operator, value};
        const rule = toRule({match: 'and', list: [condition]})!;
        expect(evaluateRule(rule, () => answer)).toBe(expected);
        expect(toConditions(rule)).toEqual({match: 'and', list: [condition]});
    });

    it('combines conditions', () => {
        const list: Condition[] = [{name: 'a', operator: 'is', value: 'x'}, {name: 'b.r', operator: 'more', value: 1}];
        for (const match of ['and', 'or'] as const) {
            expect(toConditions(toRule({match, list}))).toEqual({match, list});
        }
        expect(toRule({match: 'or', list: []})).toBeUndefined();
        expect(toConditions(undefined)).toEqual({match: 'and', list: []});
    });

    it('leaves other rules alone', () => {
        const rules: Rule[] = [
            true, {'!!': {var: 'q'}}, {'<': [1, {var: 'q'}, 5]}, {'==': [{var: ['q', 0]}, 1]}, {'==': [{var: 'a'}, {var: 'b'}]},
            {and: [{or: [{'==': [{var: 'a'}, 1]}]}]}, {'!': [{'==': [{var: 'a'}, 1]}]}, {'==': [{var: 'a'}, true]},
        ];
        for (const rule of rules) {
            expect(toConditions(rule), JSON.stringify(rule)).toBeNull();
        }
    });
});

describe('formulas', () => {
    it('writes and reads', () => {
        const values: {[operation: string]: number} = {sum: 9, average: 4.5, min: 3, max: 6, difference: 3};
        for (const [operation, expected] of Object.entries(values)) {
            const formula = {operation: operation as 'sum', names: ['a', 'b']};
            const rule = writeFormula(formula);
            expect(evaluateRule(rule, name => name === 'a' ? 6 : 3)).toBe(expected);
            expect(readFormula(rule)).toEqual(formula);
        }
        for (const rule of [1, {'+': [{var: 'a'}, 1]}, {'/': [{'+': [{var: 'a'}]}, 2]}, {if: [true, 1]}] as Rule[]) {
            expect(readFormula(rule)).toBeNull();
        }
    });
});

describe('content', () => {
    it('edits paragraphs as text', () => {
        const plain = 'One & <two>\nlines\n\nNext';
        expect(textToHtml(plain)).toBe('<p>One &amp; &lt;two&gt;<br>lines</p><p>Next</p>');
        for (const value of ['', plain, 'a', '&lt;', 'a\n\n\nb', ' a\n']) {
            expect(htmlToText(textToHtml(value))).toBe(value);
        }
        for (const html of ['<p>a <b>b</b></p>', '<p class="x">a</p>', 'a', '<p>&nbsp;</p>', '<ul><li>a</li></ul>']) {
            expect(htmlToText(html)).toBeNull();
        }
    });
});

describe('new types', () => {
    it('keeps a random order for types that have one', () => {
        const options = ['x', 'y'].map(key => ({key, label: key}));
        const random = {options, randomizeOptions: true, anchorLastOptions: ['y']};
        const old: Survey = {...survey, pages: [{id: 'p', questions: [{key: 'a', type: 'single_choice', label: '', ...random}]}]};
        const next = (type: Question['type']) => questionsOf(switchType(old, 'a', type, 'q_1', {}, defaults))[0]!;
        expect(next('ranked_choice')).toMatchObject(random);
        expect(next('likert_matrix').randomizeOptions).toBeUndefined();
        expect(withOptions(next('ranked_choice'), [options[0]!])).toEqual({options: [options[0]], anchorLastOptions: undefined});
        expect(withOptions(createQuestion('single_choice', 'q', defaults), [])).toEqual({options: []});
    });

    it('gives a published column another key when its type changes', () => {
        const {columns = []} = createQuestion('repeating_table', 'q', defaults);
        expect(switchColumn(columns, 0, 'date', [], defaults)[0]).toEqual({key: 'column_1', label: 'Column 1', type: 'date'});
        const [first] = switchColumn(columns, 0, 'choice', ['column_1', 'column_3'], defaults);
        expect(first).toMatchObject({key: 'column_4', type: 'choice', options: [{key: 'option_1'}, {key: 'option_2'}]});
        expect(switchColumn([first!], 0, 'text', [], defaults)[0]).not.toHaveProperty('options');
        expect(partsOf({key: 'q', type: 'repeating_table', label: '', columns: [first!]})).toEqual(['column_4', 'option_1', 'option_2']);
    });

    it('reads file types', () => {
        expect(parseTypes('PDF, .docx;*.txt  document,,pdf')).toEqual(['.pdf', '.docx', '.txt', 'document']);
        expect(parseTypes(' , ')).toEqual([]);
    });

    it('offers tables, points and files for conditions', () => {
        const all: Survey = {...survey, pages: [{id: 'p', questions: [createQuestion('hotspot', 'spot', defaults)]}]};
        expect(namesBefore(all, 'end')).toEqual([{name: 'spot', label: 'spot', kind: 'any'}]);
        const rule = toRule({match: 'and', list: [{name: 'spot', operator: 'answered', value: ''}]});
        expect(evaluateRule(rule!, () => [{x: 1, y: 2}])).toBe(true);
        expect(evaluateRule(rule!, () => null)).toBe(false);
    });
});

describe('server', () => {
    it('finds the question of a problem', () => {
        const problem = (path: string) => ({path, code: 'blank', text: '', blocksdraft: false});
        const placed = placeProblems(['pages.1.questions.0.label', 'pages.0.visibleIf', 'pages', 'pages.9'].map(problem), survey);
        expect(placed.map(({page, question}) => [page, question]))
            .toEqual([['page_2', 'c'], ['page_1', null], [null, null], [null, null]]);
        const paths = ['actions.0.subject', 'actions.0.body', 'pages.0.questions.0.label', 'pages.0.questions.1.label'];
        expect(distinctProblems(placeProblems(paths.map(problem), survey)).map(({path}) => path)).toEqual([paths[0], paths[2], paths[3]]);
    });

    it('sends and reads JSON', async() => {
        const call = vi.fn().mockResolvedValue({survey: JSON.stringify(survey), used: '{}', version: 2});
        const client = createBuilderClient(call, vi.fn(), 7);
        expect(await client.load()).toEqual({survey, used: {}, version: 2});
        await client.save(survey, 'abc', true);
        expect(call).toHaveBeenLastCalledWith('save_version', {cmid: 7, survey: JSON.stringify(survey), revision: 'abc', publish: true});
        expect(isConflict({errorcode: 'error:conflict'})).toBe(true);
        expect(isConflict(new Error('x'))).toBe(false);
    });

    it('gives new questions a structure that works', () => {
        const all: Survey = {...survey, pages: [{id: 'p', questions: TYPES.map((type, i) => createQuestion(type, `q_${i}`, defaults))}]};
        expect(evaluate(all, {q_0: 'option_2', q_2: ['option_3', 'option_1'], q_5: 7, q_8: [{column_1: 'x'}]}).errors).toEqual({});
    });
});

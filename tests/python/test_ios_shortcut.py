import importlib.util
import unittest
from pathlib import Path
from urllib.parse import parse_qs, quote, urlsplit


ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location('build_ios_shortcut', ROOT / 'tools' / 'build-ios-shortcut.py')
BUILDER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(BUILDER)


class ShareToDocketShortcutTest(unittest.TestCase):
    def setUp(self):
        self.workflow = BUILDER.load_workflow()
        self.actions = self.workflow['WFWorkflowActions']

    def test_setup_storage_is_validated_before_it_is_written(self):
        identifiers = [action['WFWorkflowActionIdentifier'] for action in self.actions]
        match_index = identifiers.index('is.workflow.actions.text.match')
        match_group = self.actions[match_index + 1]['WFWorkflowActionParameters']['GroupingIdentifier']
        guard = next(
            index for index, action in enumerate(self.actions)
            if action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
            and action['WFWorkflowActionParameters'].get('WFCondition') == 100
            and action['WFWorkflowActionParameters'].get('GroupingIdentifier') == match_group
        )
        otherwise = next(
            index for index, action in enumerate(self.actions)
            if index > guard
            and action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
            and action['WFWorkflowActionParameters'].get('GroupingIdentifier') == match_group
            and action['WFWorkflowActionParameters'].get('WFControlFlowMode') == 1
        )
        stored = identifiers.index('is.workflow.actions.setstoredcontent')
        cleared = identifiers.index('is.workflow.actions.deletestoredcontent')

        self.assertLess(match_index, guard)
        self.assertLess(guard, stored)
        self.assertLess(stored, otherwise)
        self.assertLess(otherwise, cleared)
        self.assertEqual(self.actions[stored]['WFWorkflowActionParameters']['WFStoredContentKey'], 'docket_url')
        self.assertEqual(self.actions[cleared]['WFWorkflowActionParameters']['WFStoredContentKey'], 'docket_url')
        self.assertEqual(self.workflow['WFWorkflowImportQuestions'], [])

    def test_shared_file_is_confirmation_first_and_named_consistently(self):
        identifiers = [action['WFWorkflowActionIdentifier'] for action in self.actions]

        self.assertIn('is.workflow.actions.openurl', identifiers)
        self.assertNotIn('is.workflow.actions.geturlcontents', identifiers)
        self.assertNotIn('is.workflow.actions.downloadurl', identifiers)
        self.assertNotIn('app.thedocket.uk', repr(self.workflow))
        self.assertEqual(
            set(self.workflow['WFWorkflowInputContentItemClasses']),
            {'WFSafariWebPageContentItem', 'WFURLContentItem', 'WFStringContentItem', 'WFRichTextContentItem'},
        )
        BUILDER.validate_workflow(self.workflow)

    def test_native_url_extraction_feeds_first_link_without_punctuation_rewrite(self):
        identifiers = [action['WFWorkflowActionIdentifier'] for action in self.actions]
        links_index = identifiers.index('is.workflow.actions.detect.link')
        links_uuid = self.actions[links_index]['WFWorkflowActionParameters']['UUID']
        links_guard = next(
            index for index, action in enumerate(self.actions)
            if action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
            and action['WFWorkflowActionParameters'].get('GroupingIdentifier') == 'C59A440D-4F85-49D8-8E6B-E0BDE947A637'
            and action['WFWorkflowActionParameters'].get('WFCondition') == 100
        )
        first_index = identifiers.index('is.workflow.actions.getitemfromlist')
        text_index = next(
            index for index, action in enumerate(self.actions[links_index + 1:], links_index + 1)
            if action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.gettext'
        )
        encode_index = identifiers.index('is.workflow.actions.urlencode')
        expected_reference = {'OutputUUID': links_uuid, 'Type': 'ActionOutput', 'OutputName': 'URLs'}
        self.assertLess(links_index, links_guard)
        self.assertLess(links_guard, first_index)
        self.assertLess(first_index, text_index)
        self.assertLess(first_index, encode_index)
        self.assertEqual(
            self.actions[links_guard]['WFWorkflowActionParameters']['WFInput']['Variable']['Value'],
            expected_reference,
        )
        self.assertEqual(self.actions[first_index]['WFWorkflowActionParameters']['WFInput']['Value'], expected_reference)
        first_uuid = self.actions[first_index]['WFWorkflowActionParameters']['UUID']
        text_parameter = self.actions[text_index]['WFWorkflowActionParameters']['WFTextActionText']['Value']['attachmentsByRange']['{0, 1}']
        self.assertEqual(text_parameter['OutputUUID'], first_uuid)
        self.assertEqual(text_parameter['OutputName'], 'Item from List')
        text_uuid = self.actions[text_index]['WFWorkflowActionParameters']['UUID']
        encoded_input = self.actions[encode_index]['WFWorkflowActionParameters']['WFInput']['Value']['attachmentsByRange']['{0, 1}']
        self.assertEqual(encoded_input['OutputUUID'], text_uuid)
        self.assertEqual(encoded_input['OutputName'], 'Text')
        self.assertFalse(any(
            action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.text.replace'
            and action['WFWorkflowActionParameters'].get('WFReplaceTextFind') == '[.,;:!?)\'\"]+$'
            for action in self.actions[links_index + 1:encode_index]
        ))

    def test_url_fixtures_round_trip_through_the_confirmation_query(self):
        fixtures = [
            ('https://en.wikipedia.org/wiki/Jeopardy!', 'https://en.wikipedia.org/wiki/Jeopardy!'),
            ('https://en.wikipedia.org/wiki/Help!_(film)', 'https://en.wikipedia.org/wiki/Help!_(film)'),
            ('https://example.com/search?q=one+two&next=%2F#part!_(film)', 'https://example.com/search?q=one+two&next=%2F#part!_(film)'),
            ('Read https://example.com/story. Then read the next item.', 'https://example.com/story'),
            ('See https://example.com/Help!_(film). More prose follows.', 'https://example.com/Help!_(film)'),
        ]
        for shared_input, native_url_output in fixtures:
            with self.subTest(shared_input=shared_input):
                preview = 'https://docket.example/share?url=' + quote(native_url_output, safe='')
                self.assertEqual(parse_qs(urlsplit(preview).query)['url'][0], native_url_output)

    def test_no_link_branch_has_an_error_and_stop(self):
        actions = self.actions
        guard_index = next(
            index for index, action in enumerate(actions)
            if action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
            and action['WFWorkflowActionParameters'].get('GroupingIdentifier') == 'C59A440D-4F85-49D8-8E6B-E0BDE947A637'
            and action['WFWorkflowActionParameters'].get('WFCondition') == 100
        )
        group = actions[guard_index]['WFWorkflowActionParameters']['GroupingIdentifier']
        otherwise_index = next(
            index for index, action in enumerate(actions[guard_index + 1:], guard_index + 1)
            if action['WFWorkflowActionParameters'].get('GroupingIdentifier') == group
            and action['WFWorkflowActionParameters'].get('WFControlFlowMode') == 1
        )
        end_index = next(
            index for index, action in enumerate(actions[otherwise_index + 1:], otherwise_index + 1)
            if action['WFWorkflowActionParameters'].get('GroupingIdentifier') == group
            and action['WFWorkflowActionParameters'].get('WFControlFlowMode') == 2
        )
        no_link_branch = actions[otherwise_index + 1:end_index]
        alert = next(action for action in no_link_branch if action['WFWorkflowActionIdentifier'] == 'is.workflow.actions.alert')
        self.assertEqual(alert['WFWorkflowActionParameters']['WFAlertActionTitle'], 'No link found')
        self.assertIn('is.workflow.actions.exit', [action['WFWorkflowActionIdentifier'] for action in no_link_branch])


if __name__ == '__main__':
    unittest.main()

import plistlib
import subprocess
import tempfile
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
TEMPLATE = ROOT / 'tools' / 'Share-to-Docket.workflow.plist'
OUTPUT = ROOT / 'resources' / 'downloads' / 'Share to Docket.shortcut'


def load_workflow():
    with TEMPLATE.open('rb') as stream:
        return plistlib.load(stream)


def action_index(actions, identifier):
    return next(index for index, entry in enumerate(actions) if entry['WFWorkflowActionIdentifier'] == identifier)


def validate_workflow(workflow):
    actions = workflow['WFWorkflowActions']
    identifiers = [entry['WFWorkflowActionIdentifier'] for entry in actions]
    stored_actions = [entry for entry in actions if entry['WFWorkflowActionIdentifier'] in {
        'is.workflow.actions.getstoredcontent',
        'is.workflow.actions.setstoredcontent',
        'is.workflow.actions.deletestoredcontent',
    }]
    output_uuids = {
        entry['WFWorkflowActionParameters']['UUID']
        for entry in actions
        if entry['WFWorkflowActionParameters'].get('UUID')
    }
    referenced_uuids = []

    def collect_references(value):
        if isinstance(value, dict):
            if value.get('Type') == 'ActionOutput':
                referenced_uuids.append(value.get('OutputUUID'))
            for child in value.values():
                collect_references(child)
        elif isinstance(value, list):
            for child in value:
                collect_references(child)

    collect_references(actions)
    assert all(reference in output_uuids for reference in referenced_uuids)
    assert workflow.get('WFWorkflowImportQuestions') == []
    assert set(workflow['WFWorkflowInputContentItemClasses']) >= {
        'WFSafariWebPageContentItem', 'WFURLContentItem', 'WFStringContentItem', 'WFRichTextContentItem'
    }
    assert len(stored_actions) == 3
    assert {entry['WFWorkflowActionParameters']['WFStoredContentKey'] for entry in stored_actions} == {'docket_url'}
    match_index = identifiers.index('is.workflow.actions.text.match')
    match_group = actions[match_index + 1]['WFWorkflowActionParameters']['GroupingIdentifier']
    valid_guard_index = next(
        index for index, entry in enumerate(actions)
        if entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
        and entry['WFWorkflowActionParameters'].get('WFCondition') == 100
        and entry['WFWorkflowActionParameters'].get('GroupingIdentifier') == match_group
    )
    otherwise_index = next(
        index for index, entry in enumerate(actions)
        if index > valid_guard_index
        and entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
        and entry['WFWorkflowActionParameters'].get('GroupingIdentifier') == match_group
        and entry['WFWorkflowActionParameters'].get('WFControlFlowMode') == 1
    )
    success_store_index = identifiers.index('is.workflow.actions.setstoredcontent')
    clear_index = identifiers.index('is.workflow.actions.deletestoredcontent')
    alert_index = next(
        index for index, entry in enumerate(actions)
        if entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.alert'
        and entry['WFWorkflowActionParameters'].get('WFAlertActionTitle') == 'Docket address cleared'
    )
    assert valid_guard_index < success_store_index < otherwise_index
    assert otherwise_index < clear_index < alert_index
    store_input = actions[success_store_index]['WFWorkflowActionParameters']['WFInput']['Value']['attachmentsByRange']['{0, 1}']
    assert store_input['OutputUUID'] == actions[match_index - 1]['WFWorkflowActionParameters']['UUID']
    assert store_input['OutputName'] == 'Updated Text'
    assert actions[success_store_index]['WFWorkflowActionParameters']['WFStoredContentKey'] == 'docket_url'
    assert actions[clear_index]['WFWorkflowActionParameters']['WFStoredContentKey'] == 'docket_url'
    links_index = identifiers.index('is.workflow.actions.detect.link')
    links_uuid = actions[links_index]['WFWorkflowActionParameters']['UUID']
    links_reference = {'OutputUUID': links_uuid, 'Type': 'ActionOutput', 'OutputName': 'URLs'}
    links_guard = next(
        entry for entry in actions
        if entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.conditional'
        and entry['WFWorkflowActionParameters'].get('GroupingIdentifier') == 'C59A440D-4F85-49D8-8E6B-E0BDE947A637'
        and entry['WFWorkflowActionParameters'].get('WFCondition') == 100
    )
    first_link = next(entry for entry in actions if entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.getitemfromlist')
    link_text = next(
        entry for entry in actions[links_index + 1:]
        if entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.gettext'
    )
    encode_index = identifiers.index('is.workflow.actions.urlencode')
    assert links_guard['WFWorkflowActionParameters']['WFInput']['Variable']['Value'] == links_reference
    assert first_link['WFWorkflowActionParameters']['WFInput']['Value'] == links_reference
    first_link_uuid = first_link['WFWorkflowActionParameters']['UUID']
    text_input = link_text['WFWorkflowActionParameters']['WFTextActionText']['Value']['attachmentsByRange']['{0, 1}']
    assert text_input['OutputUUID'] == first_link_uuid
    assert text_input['OutputName'] == 'Item from List'
    text_uuid = link_text['WFWorkflowActionParameters']['UUID']
    encode_input = actions[encode_index]['WFWorkflowActionParameters']['WFInput']['Value']['attachmentsByRange']['{0, 1}']
    assert encode_input['OutputUUID'] == text_uuid
    assert encode_input['OutputName'] == 'Text'
    assert not any(
        entry['WFWorkflowActionIdentifier'] == 'is.workflow.actions.text.replace'
        and entry['WFWorkflowActionParameters'].get('WFReplaceTextFind') == '[.,;:!?)\'\"]+$'
        for entry in actions[links_index + 1:encode_index]
    )
    assert 'is.workflow.actions.openurl' in identifiers
    assert 'is.workflow.actions.url' in identifiers
    assert 'is.workflow.actions.downloadurl' not in identifiers
    assert 'app.thedocket.uk' not in repr(workflow)
    assert 'WFStoredContentKey' in repr(workflow)


def build():
    workflow = load_workflow()
    validate_workflow(workflow)
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)

    with tempfile.TemporaryDirectory() as temporary_directory:
        temporary_path = Path(temporary_directory)
        plist_path = temporary_path / 'Share-to-Docket.plist'
        unsigned_path = temporary_path / 'Share to Docket-unsigned.shortcut'
        signed_path = temporary_path / 'Share to Docket.shortcut'
        with plist_path.open('wb') as stream:
            plistlib.dump(workflow, stream, fmt=plistlib.FMT_XML, sort_keys=False)
        subprocess.run(['plutil', '-convert', 'binary1', '-o', str(unsigned_path), str(plist_path)], check=True)
        subprocess.run(['shortcuts', 'sign', '--mode', 'anyone', '--input', str(unsigned_path), '--output', str(signed_path)], check=True)
        OUTPUT.write_bytes(signed_path.read_bytes())

    return OUTPUT


if __name__ == '__main__':
    print(build())

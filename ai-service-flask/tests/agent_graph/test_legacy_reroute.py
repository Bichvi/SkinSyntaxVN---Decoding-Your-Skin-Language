"""Knowledge questions with a safety concern must reach the agent, not the legacy bot."""
import pytest
from langchain_core.messages import AIMessage

from agent_graph.graph import build_graph, run_turn
from agent_graph.state import ConvState
from agent_graph.tools import ToolContext
from graph_sync import conflicts
from fakes import FakeGraphTools, FakePhp, ScriptedChatModel, ScriptedRouter
from test_graph import claims, output


@pytest.fixture(autouse=True)
def hermetic_rules(monkeypatch):
    real = conflicts.load_rule_set
    # An explicit path loads only the reviewed YAML rules, never the admin rules stored in the database.
    monkeypatch.setattr(conflicts, 'load_rule_set', lambda *a, **k: real(conflicts.CONFLICT_RULES_PATH))


def _ctx():
    return ToolContext(claims=claims(), php=FakePhp(), cart_snapshot=[], emit=lambda *_a: None,
                       state=ConvState(), graph_tools=FakeGraphTools(), text_search=lambda _r: {'sections': []})


def _run(message):
    legacy_calls = []

    def legacy(msg, payload):
        legacy_calls.append(msg)
        return {'answer': 'legacy answer'}

    model = ScriptedChatModel(responses=[AIMessage(content='agent answer')])
    graph = build_graph(ScriptedRouter(output('KNOWLEDGE')), lambda tools: model.bind_tools(tools), legacy)
    list(run_turn(graph, message=message, ctx=_ctx(), history=[], recent_turns=[], legacy_payload={}))
    return legacy_calls, model


def test_conflict_question_skips_legacy_and_reaches_agent():
    legacy_calls, model = _run('Benzoyl peroxide 5% với tretinoin bôi chung một lúc buổi tối được không?')
    assert legacy_calls == []
    assert model.calls


def test_plain_knowledge_question_keeps_legacy_path():
    legacy_calls, model = _run('Niacinamide là gì?')
    assert legacy_calls == ['Niacinamide là gì?']
    assert not model.calls

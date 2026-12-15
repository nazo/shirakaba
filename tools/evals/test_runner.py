"""Exercise the turn protocol without an API key or a paid model."""

import io
import json
from types import SimpleNamespace
from unittest import TestCase, main
from unittest.mock import patch

import runner


def response(command):
    return io.BytesIO(
        json.dumps(
            {
                "choices": [{"message": {"content": command}}],
                "usage": {"prompt_tokens": 100, "completion_tokens": 10},
            }
        ).encode()
    )


class TurnTests(TestCase):
    def setUp(self):
        self.args = SimpleNamespace(model="fixture", turns=2, timeout=30, prices=[1, 2])
        self.record = {}

    @patch.dict("os.environ", {"EVAL_ENDPOINT": "https://example.invalid/chat"})
    @patch("runner.urllib.request.build_opener")
    @patch("runner.sandbox", return_value=(0, "hello"))
    def test_host_forwards_output_and_counts_all_turns(self, shell, opener):
        send = opener.return_value.open
        send.side_effect = [response("echo hello"), response("DONE")]
        runner.run_agent(None, None, "task", self.args, self.record)
        self.assertEqual(shell.call_count, 1)
        request = send.call_args.args[0]
        self.assertEqual(request.full_url, "https://example.invalid/chat")
        self.assertEqual(
            json.loads(request.data)["messages"][-1]["content"], "Exit 0\nhello"
        )
        self.assertEqual(self.record["usage"], dict(input=200, output=20, cost=0.00024))
        self.assertNotIn("agentFailure", self.record)

    @patch("runner.sandbox", return_value=(0, '{"done":false}'))
    def test_turn_limit_and_missing_usage(self, shell):
        self.args.model = None
        self.args.agent = "step {turn}"
        runner.run_agent(None, None, "task", self.args, self.record)
        self.assertEqual(shell.call_count, 2)
        self.assertEqual(shell.call_args.args[2], "step 2")
        self.assertEqual(self.record["agentFailure"], "turn-limit")
        self.assertEqual(self.record["usage"], dict(input=None, output=None, cost=None))

    @patch("runner.sandbox", return_value=(124, "timeout"))
    def test_timeout_stops_the_loop(self, shell):
        self.args.model = None
        self.args.agent = "step"
        runner.run_agent(None, None, "task", self.args, self.record)
        self.assertEqual(shell.call_count, 1)
        self.assertEqual(self.record["agentFailure"], "timeout")


if __name__ == "__main__":
    main()

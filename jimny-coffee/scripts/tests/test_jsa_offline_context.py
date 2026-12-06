import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import jsa_qwen3_learning as learning


class OfflineContextTest(unittest.TestCase):
    def test_snapshot_preserves_existing_model_artifacts_without_ollama(self):
        ctx = {'as_of': '2026-12-05', 'dataset_fingerprint': 'a' * 64,
               'verified_real_sales': False}
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            old = {'Modelfile': b'old model', 'manifest.json': b'old manifest',
                   'context.json': b'old context'}
            for name, data in old.items():
                (root / name).write_bytes(data)
            with patch.object(learning, 'read_verified_context', return_value=ctx), \
                 patch.object(learning.subprocess, 'run', side_effect=AssertionError('Ollama must not run')):
                result = learning.publish_offline_context(root, root)
            self.assertFalse(result['model_changed'])
            self.assertEqual(json.loads((root / 'offline-context.json').read_bytes()), ctx)
            self.assertEqual(result['context_sha256'], learning.sha((root / 'offline-context.json').read_bytes()))
            for name, data in old.items():
                self.assertEqual((root / name).read_bytes(), data)

    def test_invalid_snapshot_does_not_replace_existing_context(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            target = root / 'offline-context.json'
            target.write_bytes(b'previous')
            with patch.object(learning, 'read_verified_context', side_effect=learning.LearningError('invalid snapshot')):
                with self.assertRaises(learning.LearningError):
                    learning.publish_offline_context(root, root)
            self.assertEqual(target.read_bytes(), b'previous')

    def test_unified_runner_does_not_recreate_alias(self):
        runner = Path(learning.__file__).with_name('Run-JsaUnified.ps1').read_text(encoding='utf-8-sig')
        self.assertIn("'snapshot-context'", runner)
        self.assertNotIn("'refresh','--apply'", runner)


if __name__ == '__main__':
    unittest.main()

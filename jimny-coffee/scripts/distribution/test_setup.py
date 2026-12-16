import importlib.util, os, re, tempfile, unittest
from pathlib import Path
from unittest.mock import patch
spec=importlib.util.spec_from_file_location('setup_dist',Path(__file__).with_name('setup.py'));m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
class SetupTests(unittest.TestCase):
    def test_key_random(self):
        import base64
        a,b=m.key(),m.key();self.assertNotEqual(a,b);self.assertEqual(len(base64.b64decode(a.split(':',1)[1])),32)
    def test_exclusive_file(self):
        with tempfile.TemporaryDirectory() as d:
            f=Path(d)/'.env';m.write_new(f,'first');self.assertRaises(FileExistsError,m.write_new,f,'second');self.assertEqual(f.read_text(),'first')
    def test_docker_unique(self):
        with tempfile.TemporaryDirectory() as d:
            a,b=Path(d)/'a',Path(d)/'b';m.docker_env(a);m.docker_env(b);self.assertNotEqual(a.read_text(),b.read_text());self.assertRegex(a.read_text(),r'COMPOSE_PROJECT_NAME=jimny_[a-f0-9]{10}');self.assertRaises(RuntimeError,m.docker_env,a)
    def test_inherited_db_rejected(self):
        with patch.dict(os.environ,{'DB_PASSWORD':'test-only'},clear=True):self.assertRaises(RuntimeError,m.check_environment)
    def test_inherited_mysql_root_password_rejected(self):
        with patch.dict(os.environ,{'MYSQL_ROOT_PASSWORD':'test-only'},clear=True):self.assertRaises(RuntimeError,m.check_environment)
    def test_docker_missing_cli_no_env_created(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            with patch.object(m,'ROOT',root),patch.object(m.shutil,'which',return_value=None):self.assertRaises(RuntimeError,m.docker)
            self.assertFalse((root/'.env.docker').exists())
    def test_existing_env_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d);(root/'.env').write_text('existing');
            with patch.object(m,'ROOT',root):self.assertRaises(RuntimeError,m.native)
            self.assertEqual((root/'.env').read_text(),'existing')
    def test_invalid_value(self):
        with patch('builtins.input',return_value='satar_acceptance'):self.assertRaises(RuntimeError,m.value,'db',r'jimny_[a-z0-9_]+')
if __name__=='__main__':unittest.main()

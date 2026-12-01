"""Upload only the Atmospheric Evening design, preserving live application code."""
from pathlib import Path
import importlib.util, time
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('beget',ROOT/'scripts/deploy-beget-password.py')
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
cfg=mod.load_env(mod.ENV_FILE)
client=mod.paramiko.SSHClient();client.load_system_host_keys();client.set_missing_host_key_policy(mod.paramiko.WarningPolicy())
client.connect(cfg['BEGET_SSH_HOST'],username=cfg['BEGET_SSH_USER'],password=cfg['BEGET_SSH_PASSWORD'],timeout=25,allow_agent=False,look_for_keys=False)
sftp=client.open_sftp();base=mod.REMOTE_DIR
with sftp.open(base+'/index.html','rb') as f: original=f.read()
text=original.decode('utf-8')
assert '</head>' in text,'Unexpected live index'
backup='deploy_backups/WeApp-design-'+time.strftime('%Y%m%d-%H%M%S')
mod.ensure_remote_dir(sftp,backup)
with sftp.open(backup+'/index.html','wb') as f:f.write(original)
files=[ROOT/'public_html/css/atmospheric-evening.css',ROOT/'public_html/js/atmospheric-evening.js']+list((ROOT/'public_html/assets/atmospheric-evening').rglob('*'))
for local in files:
 if not local.is_file():continue
 remote=base+'/'+local.relative_to(ROOT/'public_html').as_posix()
 mod.ensure_remote_dir(sftp,str(Path(remote).parent).replace('\\','/'))
 try:
  with sftp.open(remote,'rb') as f:old=f.read()
  dest=backup+'/'+local.relative_to(ROOT/'public_html').as_posix();mod.ensure_remote_dir(sftp,str(Path(dest).parent).replace('\\','/'))
  with sftp.open(dest,'wb') as f:f.write(old)
 except FileNotFoundError:pass
 sftp.put(str(local),remote+'.design-new');sftp.posix_rename(remote+'.design-new',remote)
marker='<link rel="stylesheet" href="css/atmospheric-evening.css?v=20261201a" />\n    <script defer src="js/atmospheric-evening.js?v=20261201a"></script>'
if 'css/atmospheric-evening.css' not in text:text=text.replace('</head>',marker+'\n  </head>')
with sftp.open(base+'/index.html','rb') as f:assert f.read()==original,'Live index changed during deploy; retry'
with sftp.open(base+'/index.html.design-new','wb') as f:f.write(text.encode('utf-8'))
sftp.posix_rename(base+'/index.html.design-new',base+'/index.html')
print('Deployed design files:',sum(f.is_file() for f in files));print('Backup:',backup);print('Live: https://nostradamus-1503.ru/WeApp/')
sftp.close();client.close()

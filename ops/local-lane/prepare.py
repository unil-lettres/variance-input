#!/usr/bin/env python3
"""Initialize private local files once; never import production configuration/data."""
import base64,json,secrets,shutil,subprocess,tarfile,hashlib
from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
meta=json.loads((ROOT/'ops/local-lane/lane.json').read_text())
assert meta['productionTarget'] is False and (meta['dataKind']=='synthetic-only' or (meta['lane']=='reader-refactor' and meta['dataKind']=='isolated-demo'))
assert ROOT.parent.name=='.worktrees'
d=ROOT/'.lane'
if d.exists():raise SystemExit('Private lane state already exists; preserve it. Use lane.py validate/init/up.')
vendor_archive=ROOT.parent/'_private/production-legacy-dependencies.tar'
assert vendor_archive.is_file(),'Supply the reviewed private legacy dependency archive first'
expected=json.loads((ROOT/'ops/local-lane/legacy-dependencies.json').read_text())
for ref in set(meta['runtimeImages'].values()):
 p=subprocess.run(['docker','--context','desktop-linux','image','inspect',ref],capture_output=True)
 assert p.returncode==0,'Missing pinned local image; load the reviewed private artifact before preparation'
d.mkdir(mode=0o700)
for path in ['uploads/pdf','uploads_images','variance_data','storage/app/public/uploads','storage/app/private','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap-cache','build']:(d/path).mkdir(parents=True,exist_ok=True)
password=secrets.token_hex(24)
app={'APP_NAME':'VarianceLocal','APP_ENV':'local','APP_DEBUG':'false','APP_KEY':'base64:'+base64.b64encode(secrets.token_bytes(32)).decode(),'APP_URL':f"http://127.0.0.1:{meta['port']}",'ADMIN_BASE_PATH':'admin','DB_CONNECTION':'mysql','DB_HOST':'mariadb','DB_PORT':'3306','DB_DATABASE':'variance_lane','DB_USERNAME':'variance_lane','DB_PASSWORD':password,'QUEUE_CONNECTION':'database','CACHE_STORE':'file','SESSION_DRIVER':'file','SESSION_COOKIE':meta['project'].replace('-','_'),'SESSION_SECURE_COOKIE':'false','REDIS_HOST':'redis','REDIS_PREFIX':meta['project']+'_','CACHE_PREFIX':meta['project']+'_','MAIL_MAILER':'log','LARAVEL_RUN_MIGRATIONS_ON_BOOT':'false','QUEUE_WORKERS':'1','MEDITE_URL':'http://medite:5000','HEALTHCHECK_DISK_WARN_GB':'1','HEALTHCHECK_DISK_CRIT_GB':'0'}
db={'MARIADB_DATABASE':'variance_lane','MARIADB_USER':'variance_lane','MARIADB_PASSWORD':password,'MARIADB_ROOT_PASSWORD':secrets.token_hex(24)}
reader={'MYSQL_SERVERNAME_PROD':'mariadb','MYSQL_SERVERNAME_DEV':'mariadb','MYSQL_DATABASE':'variance_lane','MYSQL_USER':'variance_lane','MYSQL_PASSWORD':password}
for name,values in [('laravel.env',app),('database.env',db),('reader.env',reader)]:
 p=d/name;p.write_text(''.join(k+'='+v+'\n' for k,v in values.items()));p.chmod(0o600)
(d/'images.env').write_text('LANE_LARAVEL_IMAGE='+meta['runtimeImages']['laravel']+'\nLANE_MEDITE_IMAGE='+meta['runtimeImages']['medite']+'\n')
(d/'reader-dotenv').write_text('# Synthetic local connection settings supplied by the container environment.\n')
with tarfile.open(vendor_archive) as archive:
 for member in archive.getmembers():
  assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
 archive.extractall(d/'legacy-vendor')
assert all(hashlib.sha256((d/'legacy-vendor'/r['path']).read_bytes()).hexdigest()==r['sha256'] for r in expected)
for p in ['variance/uploads/pdf','variance/uploads_images','variance/vendor','laravel/public/build','laravel/storage/app/public']:(ROOT/p).mkdir(parents=True,exist_ok=True)
for rel in ['php','dev/php']:
 p=ROOT/'variance'/rel/'settings.inc.php'
 if not p.exists():shutil.copy2(ROOT/'variance'/rel/'settings.inc.example.php',p)
print(json.dumps({'prepared':meta['lane'],'credentials':'new local-only values','dataImported':False}))

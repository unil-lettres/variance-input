#!/usr/bin/env python3
"""Local-only image replacement/rollback proof; never targets a VM."""
import importlib.util,json,time,urllib.request,urllib.error,hashlib,subprocess
from pathlib import Path
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('lane',HERE/'lane.py');lane=importlib.util.module_from_spec(spec);spec.loader.exec_module(lane)
assert lane.META['lane']=='production-maintenance'
lane.validate()
root=lane.ROOT;out=root/'.lane/hotfix-rehearsal';out.mkdir(exist_ok=True)
def docker(*args):return lane.run(lane.DOCKER+list(args)).strip()
def state(project):
 ids=docker('ps','-aq','--filter','label=com.docker.compose.project='+project).split()
 return {r['Config']['Labels']['com.docker.compose.service']:{'id':r['Id'],'image':r['Image'],'started':r['State']['StartedAt'],'running':r['State']['Running'],'restarts':r['RestartCount']} for r in json.loads(docker('inspect',*ids))}
before=state('variance-maintenance-local');other=state('variance-refactor-local')
assert len(before)==10 and len(other)==10
base=lane.META['runtimeImages']['laravel']
base_tag='variance326-maintenance-base:20261124';tag='variance326-hotfix-rehearsal:20261124'
docker('tag',base,base_tag)
routes=(root/'laravel/routes/web.php').read_bytes()
assert b'operation326-rehearsal' not in routes
(out/'web.php').write_bytes(routes+b"\nRoute::get('/operation326-rehearsal', fn () => response('maintenance-image-rehearsal'));\n")
(out/'Dockerfile').write_text('FROM '+base_tag+'\nCOPY web.php /var/www/html/routes/web.php\n')
result=subprocess.run(lane.DOCKER+['build','--pull=false','--network=none','--platform=linux/amd64','-t',tag,str(out)],cwd=root,env=lane.ENV,text=True,capture_output=True)
(out/'build.log').write_text(result.stdout+result.stderr)
assert result.returncode==0,'See local build.log'
candidate=json.loads(docker('image','inspect',tag))[0]['Id']
override=out/'override.json';override.write_text(json.dumps({'services':{'laravel':{'image':candidate}}}))
def compose(*args):return lane.run(lane.COMPOSE+['-f',str(override)]+list(args))
def endpoint(port):
 try:
  r=urllib.request.urlopen(f'http://127.0.0.1:{port}/admin/operation326-rehearsal',timeout=5)
  return r.status,r.read().decode()
 except urllib.error.HTTPError as e:return e.code,''
assert endpoint(18181)[0]==404 and endpoint(18182)[0]==404
applied=False
try:
 compose('up','-d','--no-deps','--pull','never','laravel');applied=True
 for _ in range(30):
  try:
   if endpoint(18181)==(200,'maintenance-image-rehearsal'):break
  except Exception:pass
  time.sleep(1)
 else:raise RuntimeError('New image response missing')
 assert endpoint(18182)[0]==404 and state('variance-refactor-local')==other
 current=state('variance-maintenance-local')
 assert all(current[k]==v for k,v in before.items() if k!='laravel')
 # Prove image rollback without database or media restoration.
 lane.compose('up','-d','--no-deps','--pull','never','laravel')
 for _ in range(30):
  try:
   if endpoint(18181)[0]==404:break
  except Exception:pass
  time.sleep(1)
 else:raise RuntimeError('Image rollback response missing')
 assert state('variance-refactor-local')==other
 checks=lane.check()
 report={'scope':'local synthetic rehearsal only','baseImage':base,'candidateImage':candidate,'imageReplacementVerified':True,'imageRollbackVerified':True,'otherMaintenanceServicesPreserved':9,'allRefactorContainersPreserved':10,'productionChanged':False,'dataRestored':False,'httpAfterRollback':checks}
 (out/'result.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report,indent=2))
finally:
 if applied and state('variance-maintenance-local')['laravel']['image']!=base:
  lane.compose('up','-d','--no-deps','--pull','never','laravel')

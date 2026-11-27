#!/usr/bin/env python3
"""Bounded local-only lifecycle for an independent Variance lane."""
import argparse, json, os, subprocess, sys, time, urllib.request, urllib.error, http.client
from pathlib import Path

ROOT=Path(__file__).resolve().parents[2]
META=json.loads((ROOT/'ops/local-lane/lane.json').read_text())
DOCKER=['docker','--context','desktop-linux']
COMPOSE=DOCKER+['compose','--project-directory',str(ROOT),'--env-file',str(ROOT/'.lane/images.env'),'-f',str(ROOT/'compose.local-lane.json')]
ENV={k:v for k,v in os.environ.items() if not k.startswith(('COMPOSE_','LANE_','DOCKER_'))}
def run(args,**kw):
 p=subprocess.run(args,cwd=ROOT,env=ENV,capture_output=True,text=True,**kw)
 if p.returncode:raise RuntimeError(p.stderr[-2500:] or p.stdout[-2500:])
 return p.stdout
def compose(*args):return run(COMPOSE+list(args))
def validate():
 assert META['project'] in {'variance-maintenance-local','variance-refactor-local'}
 assert META['productionTarget'] is False and (META['dataKind']=='synthetic-only' or (META['lane']=='reader-refactor' and META['dataKind']=='isolated-demo'))
 assert not ROOT.is_symlink() and ROOT.parent.name=='.worktrees'
 c=json.loads(compose('config','--format','json'))
 assert c['name']==META['project']
 for key,n in c['networks'].items():
  assert not n.get('external') and n['name'].startswith(META['project']+'_')
  assert key=='ingress' or n.get('internal')
 for v in c.get('volumes',{}).values():assert not v.get('external') and v['name'].startswith(META['project']+'_')
 for name,s in c['services'].items():
  assert not s.get('container_name') and not s.get('privileged') and not s.get('network_mode')
  assert s['image'].startswith('sha256:')
  assert set(s['networks'])==({'lane','ingress'} if name=='relay' else {'lane'})
  if name=='relay':assert not s.get('environment') and not s.get('env_file')
  for p in s.get('ports',[]):assert name=='relay' and p['host_ip']=='127.0.0.1' and int(p['published'])==META['port']
  for m in s.get('volumes',[]):
   if m['type']=='bind':
    src=Path(m['source']).resolve();assert ROOT in src.parents or src==ROOT,src
    assert src.exists(),src
    if not m.get('read_only'):assert ROOT/'.lane' in src.parents,src
   else:assert m['type']=='volume' and m['source']=='database'
  e=s.get('environment',{})
  if 'DB_HOST' in e:assert e['DB_HOST']=='mariadb' and e['DB_DATABASE']=='variance_lane'
  if 'MYSQL_SERVERNAME_PROD' in e:assert e['MYSQL_SERVERNAME_PROD']=='mariadb'
 return c
def seed():
 validate()
 compose('up','-d','--pull','never','mariadb','redis','laravel')
 # These guards prevent a fixture initializer being used against existing editorial data.
 guard="require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); if(config('app.env')!=='local'||config('database.connections.mysql.host')!=='mariadb'||config('database.connections.mysql.database')!=='variance_lane'){exit(41);} echo Illuminate\\Support\\Facades\\DB::selectOne('SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema=DATABASE()')->n;"
 count=int(compose('exec','-T','laravel','php','-r',guard).strip())
 if count==0:
  compose('exec','-T','laravel','php','artisan','migrate','--force','--no-interaction')
 elif not (ROOT/'.lane/fixture-initialized.json').exists():
  raise RuntimeError('Nonempty database without this lane fixture receipt; manual review required')
 if not (ROOT/'.lane/fixture-initialized.json').exists():
  cid=compose('ps','-q','laravel').strip()
  run(DOCKER+['cp',str(ROOT/'ops/local-lane/seed.php'),cid+':/tmp/variance-lane-seed.php'])
  result=json.loads(compose('exec','-T','laravel','php','/tmp/variance-lane-seed.php',META['lane']))
  (ROOT/'.lane/fixture-initialized.json').write_text(json.dumps(result,indent=2)+'\n')
  run(DOCKER+['cp',cid+':/var/www/html/public/build/.',str(ROOT/'.lane/build')])
 return {'initialized':True,'lane':META['lane'],'data':META['dataKind']}
def check():
 validate();out=[]
 paths=[('/admin/login','password'),('/lane_fixture/reader_fixture/comparaison/v1-v2','Synthetic source')]
 if META['lane']=='reader-refactor':
  paths=[('/', 'bibliothèque des réécritures'),('/catalogue','Reader fixture (1900)'),('/tutoriel','Mode de circulation'),('/a-propos','Variance critique'),('/contact','mailto:variance@unil.ch'),('/partenaires.php','Collaborateurs'),('/direction-scientifique.php','Comité scientifique'),('/index.php','Reader fixture (1900)')]+paths
  receipt=ROOT/'.lane/reader-preview-fixture.json'
  if receipt.exists() and json.loads(receipt.read_text())['state']=='prepared':
   paths.append(('/reader-preview/lane_fixture/reader_fixture/comparaison/v1-v2','Version remaniée : le voyage commence à la gare.'))
 else:paths=[('/', 'Reader fixture (1900)')]+paths
 for path,text in paths:
  req=urllib.request.Request(f"http://127.0.0.1:{META['port']}"+path)
  with urllib.request.urlopen(req,timeout=20) as r:
   body=r.read().decode();assert r.status==200 and text in body,(path,r.status,body[:150]);out.append({'path':path,'status':r.status,'contentAsserted':True})
 return {'lane':META['lane'],'checks':out}
def wait_ready():
 end=time.monotonic()+45
 while True:
  try:return check()
  except urllib.error.HTTPError as exc:
   if exc.code not in (502,503,504) or time.monotonic()>=end:raise
  except (urllib.error.URLError,http.client.HTTPException,TimeoutError,ConnectionError):
   if time.monotonic()>=end:raise
  time.sleep(1)
def main():
 p=argparse.ArgumentParser();p.add_argument('action',choices=['validate','init','up','check','stop','status']);a=p.parse_args()
 if a.action=='validate':validate();out={'valid':True,'lane':META['lane']}
 elif a.action=='init':out=seed()
 elif a.action=='up':
  validate();assert (ROOT/'.lane/fixture-initialized.json').exists(),'Run init first';compose('up','-d','--pull','never');out={'started':META['lane'],'ready':wait_ready()}
 elif a.action=='check':out=check()
 elif a.action=='stop':validate();compose('stop','--timeout','20');out={'stopped':META['lane'],'dataPreserved':True}
 else:validate();print(compose('ps'));return
 print(json.dumps(out,indent=2))
if __name__=='__main__':main()

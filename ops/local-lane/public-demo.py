#!/usr/bin/env python3
"""Install a bounded copy of five public comparisons in the isolated refactor lane.
No remote connections or production configuration. Use an operator-qualified source.
"""
import argparse, hashlib, html, json, os, re, shutil
from pathlib import Path
import lane
TABLES=('authors','works','versions','comparisons','chapters')
STATE=lane.ROOT/'.lane/public-demo'
RECEIPT=STATE/'receipt.json'
DEMO=lane.ROOT/'laravel/public/variance-design/local-demo.html'
def digest(p):
 h=hashlib.sha256()
 with p.open('rb') as f:
  for part in iter(lambda:f.read(1024*1024),b''): h.update(part)
 return h.hexdigest()
MARKER=rb'<span class="page-marker"[^>]*><span class="page-number">[^<]*</span><img[^>]*></span>'
def repair_marker_boundaries(data):
    """Move only a page marker that splits one valid UTF-8 character, never replace text."""
    before=re.sub(MARKER,b'',data)
    pattern=rb'([\xc2-\xf4][\x80-\xbf]{0,2})('+MARKER+rb')([\x80-\xbf]{1,3})'
    fixes=[]
    def repair(match):
        glyph=match[1]+match[3]
        assert len(glyph.decode('utf-8'))==1,'Not a split UTF-8 character'
        fixes.append(match.start())
        return glyph+match[2]
    result=re.sub(pattern,repair,data)
    assert re.sub(MARKER,b'',result)==before,'Text bytes changed'
    result.decode('utf-8') # Refuse all other malformed encoding; no replacement characters.
    return result,fixes
def remove_duplicate_ids(data):
    """Keep the first ID, as legacy fragment lookup did; preserve every other byte."""
    seen=set(); removed=[]
    def tag(match):
        def attribute(attr):
            identity=attr[1] or attr[2]
            if identity in seen:
                removed.append(identity.decode('ascii')); return b''
            seen.add(identity); return attr[0]
        return re.sub(rb" id=(?:\"([A-Za-z0-9_.:-]+)\"|'([A-Za-z0-9_.:-]+)')",attribute,match[0])
    result=re.sub(rb'<[A-Za-z][^>]*>',tag,data)
    return result,removed
def save(path,data):
 path.write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n');path.chmod(0o600)
def database(action):
 cid=lane.compose('ps','-q','laravel').strip();assert cid
 lane.run(lane.DOCKER+['cp',str(lane.ROOT/'ops/local-lane/public-demo.php'),cid+':/tmp/variance-public-demo.php'])
 lane.run(lane.DOCKER+['cp',str(STATE/'metadata.json'),cid+':/tmp/variance-public-demo.json'])
 return json.loads(lane.compose('exec','-T','laravel','php','/tmp/variance-public-demo.php',action))
def validate_files(receipt):
 root=lane.ROOT/'.lane/uploads'
 for rel,sha in receipt['files'].items():
  p=root/rel
  assert p.resolve()==p and p.is_file() and digest(p)==sha,'Copied file drift: '+rel
 for author in receipt['authorFolders']:
  actual={str(p.relative_to(root)) for p in (root/author).rglob('*') if p.is_file() or p.is_symlink()}
  expected={p for p in receipt['files'] if p.startswith(author+'/')}
  assert actual==expected,'Unexpected files under imported author; preserve for review'
 assert DEMO.is_file() and digest(DEMO)==receipt['indexSha256'],'Demo index drift'
def main():
 ap=argparse.ArgumentParser();ap.add_argument('action',choices=['apply','verify','restore']);ap.add_argument('--export',type=Path);ap.add_argument('--source',type=Path);a=ap.parse_args()
 lane.validate();assert lane.META['lane']=='reader-refactor' and lane.META['dataKind']=='isolated-demo'
 if a.action!='apply':
  r=json.loads(RECEIPT.read_text());assert r['state']=='prepared';validate_files(r);db=database(a.action)
  if a.action=='restore':
   for rel in r['files']: (lane.ROOT/'.lane/uploads'/rel).unlink()
   for author in r['authorFolders']:
    root=lane.ROOT/'.lane/uploads'/author
    for p in sorted(root.rglob('*'),key=lambda p:len(p.parts),reverse=True):
     if p.is_dir():p.rmdir()
    root.rmdir()
   DEMO.unlink();r['state']='restored';save(RECEIPT,r)
  print(json.dumps({'state':r['state'],'files':len(r['files']),'comparisons':len(db['ids']['comparisons']),'views':db['views']}));return
 assert a.export and a.source and not RECEIPT.exists() and not STATE.exists() and not DEMO.exists(),'Existing attempt; do not retry automatically'
 data=json.loads(a.export.read_text());assert len(data['comparisons'])==5 and 0<len(data['files'])<=10000
 source=a.source.resolve();assert source.is_dir() and source!=lane.ROOT and lane.ROOT not in source.parents
 authors=[x['folder'] for x in data['authors']]
 assert all(not (lane.ROOT/'.lane/uploads'/x).exists() for x in authors),'Existing public directory'
 total=0
 for rel,meta in data['files'].items():
  p=source/rel
  assert not Path(rel).is_absolute() and '..' not in Path(rel).parts and rel.split('/')[0] in authors
  assert p.resolve()==p and p.is_file() and p.stat().st_size==meta['bytes'],'Source path/size mismatch: '+rel
  if 'sha256' in meta:assert digest(p)==meta['sha256'],'Source content differs from production: '+rel
  else:assert int(p.stat().st_mtime)==meta['mtime'],'Source image metadata differs from production: '+rel
  total+=meta['bytes']
 assert total<2*1024**3 and shutil.disk_usage(lane.ROOT).free>total+1024**3,'Copy bound/free space'
 STATE.mkdir(mode=0o700);save(STATE/'metadata.json',{t:data[t] for t in TABLES});save(STATE/'source-inventory.json',data)
 r={'state':'preparing','sourceObservedAt':data['at'],'selectionBasis':data['selectionBasis'],'authorFolders':authors,'files':{},'sourceBytes':total,'encodingBoundaryRepairs':{},'duplicateIdRepairs':{}};save(RECEIPT,r)
 database('preflight')
 dump=lane.compose('exec','-T','mariadb','sh','-c','exec mariadb-dump --single-transaction --skip-lock-tables -uroot --password="$MARIADB_ROOT_PASSWORD" variance_lane')
 assert 'CREATE TABLE' in dump and 'Dump completed' in dump
 backup=STATE/'before.sql';backup.write_text(dump);backup.chmod(0o600);r['databaseCaptureSha256']=digest(backup);save(RECEIPT,r)
 staging=STATE/'staged';staging.mkdir()
 for rel,meta in data['files'].items():
  p=staging/rel;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(source/rel,p)
  original=digest(p)
  assert original==digest(source/rel),'Copy differs from backup: '+rel
  if rel.endswith('.xhtml'):
   repaired,offsets=repair_marker_boundaries(p.read_bytes())
   if offsets:
    p.write_bytes(repaired);r['encodingBoundaryRepairs'][rel]={'sourceSha256':original,'markerOffsets':offsets,'textWithoutPageMarkersUnchanged':True}
   adjusted,duplicates=remove_duplicate_ids(p.read_bytes())
   if duplicates:
    p.write_bytes(adjusted);r['duplicateIdRepairs'][rel]=duplicates
  if rel.endswith('.json'):
   entries=json.loads(p.read_text());assert isinstance(entries,list)
   for entry in entries:
    url=entry.get('big',entry.get('small',''));prefix='/admin/storage/uploads/' if url.startswith('/admin/storage/uploads/') else '/uploads/'
    assert url.startswith(prefix) and url[len(prefix):] in data['files'],'Uncopied facsimile'
    # Both sizes point at the verified full image; no remote/draft/thumbnail dependency.
    entry['big']='/uploads/'+url[len(prefix):]
    if 'small' in entry:entry['small']=entry['big']
   p.write_text(json.dumps(entries,ensure_ascii=False,separators=(',',':'))+'\n')
  r['files'][rel]=digest(p)
 save(RECEIPT,r)
 # Only new author directories are promoted; any interruption retains the SQL/receipt.
 for author in authors:(staging/author).rename(lane.ROOT/'.lane/uploads'/author)
 finish_install(r,data)
def finish_install(r,data):
 r['database']=database('apply');save(RECEIPT,r)
 vs={x['id']:x for x in data['versions']};ws={x['id']:x for x in data['works']};aus={x['id']:x for x in data['authors']}
 rows=[]
 for c in data['comparisons']:
  s=vs[c['source_id']];t=vs[c['target_id']];w=ws[s['work_id']];author=aus[w['author_id']]
  url='/reader-preview/'+author['folder']+'/'+w['folder']+'/comparaison/'+c['folder']
  rows.append('<li><h2>'+html.escape(w['title'])+'</h2><p>'+html.escape(author['name'])+'</p><a href="'+html.escape(url,quote=True)+'">'+'Comparaison '+str(c['number'])+' — '+html.escape(s['name'])+' → '+html.escape(t['name'])+'</a></li>')
 page='<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Démonstrations du lecteur — Variance</title><link rel="stylesheet" href="/variance-design/entry.css"><link rel="stylesheet" href="/variance-design/local-demo.css"><body class="variance-entry"><main class="demo-index"><h1>Démonstrations du lecteur</h1><p>Cinq comparaisons réelles, copiées pour la démonstration locale.</p><p>Les cinq plus récentes par date de création parmi les comparaisons actuellement publiées en production. Sélection vérifiée le 27 novembre 2026.</p><ul>'+''.join(rows)+'</ul><p><a href="/catalogue">Catalogue</a> · <a href="/">Accueil</a></p></main></body></html>'
 DEMO.write_text(page);r['indexSha256']=digest(DEMO)
 validate_files(r);database('verify');r['state']='prepared';save(RECEIPT,r)
 print(json.dumps({'state':'prepared','files':len(r['files']),'bytes':r['sourceBytes'],'rows':{k:len(v) for k,v in r['database']['ids'].items()},'views':r['database']['views']}))
if __name__=='__main__':main()

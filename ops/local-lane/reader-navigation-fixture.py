#!/usr/bin/env python3
"""Own one additive synthetic comparison, its two chapters and twelve files."""
import argparse
import hashlib
import json
from pathlib import Path
import lane


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('action', choices=['apply', 'restore', 'verify'])
    action = parser.parse_args().action
    lane.validate()
    assert lane.META['lane'] == 'reader-refactor'
    assert (lane.ROOT/'.lane/storage/app/private/lane-identity.txt').read_text() == 'reader-refactor'
    mirror = lane.ROOT/'.lane/uploads/lane_fixture/reader_fixture'
    assert mirror.is_dir() and mirror.resolve() == mirror
    fixture = lane.ROOT/'ops/local-lane/reader-navigation-fixture.php'
    container = lane.compose('ps','-q','laravel').strip()
    lane.run(lane.DOCKER+['cp',str(fixture),container+':/tmp/reader-navigation-fixture.php'])
    def database(mode, digest=''):
        return json.loads(lane.compose('exec','-T','laravel','php','/tmp/reader-navigation-fixture.php',mode,digest))
    receipt_path = lane.ROOT/'.lane/reader-navigation-fixture.json'
    receipt = json.loads(receipt_path.read_text()) if receipt_path.exists() else None
    if receipt and receipt['state'] not in ['prepared','restored']:
        raise RuntimeError('Incomplete previous fixture operation; stop for review')
    if receipt and receipt['state'] == 'prepared':
        for relative,digest in receipt['files'].items():
            file = mirror/relative
            assert file.resolve() == file and hashlib.sha256(file.read_bytes()).hexdigest() == digest, 'Fixture file drift'
        database('verify',receipt['database']['databaseSha256'])
        if action == 'restore':
            result = database('restore',receipt['database']['databaseSha256'])
            assert result == {'restored':True,'remaining':{'comparisons':[],'chapters':[]}}
            for relative in receipt['files']: (mirror/relative).unlink()
            for relative in reversed(receipt['createdDirectories']):
                directory = mirror/relative
                if not any(directory.iterdir()): directory.rmdir()
            receipt['state'] = 'restored'
            receipt_path.write_text(json.dumps(receipt,indent=2)+'\n')
        print(json.dumps({'state':receipt['state'],'files':len(receipt['files']),'databaseRows':3,'action':action}));return
    assert action == 'apply', 'No prepared fixture to verify or restore'
    assert database('preflight') == {'empty':True}
    original_receipt = json.loads((lane.ROOT/'.lane/reader-preview-fixture.json').read_text())
    assert original_receipt['state'] == 'prepared'
    files = {}
    for part,digest in original_receipt['sha256'].items():
        original = mirror/'v1-v2'/(part+'.xhtml')
        assert original.resolve() == original
        data = original.read_bytes()
        assert hashlib.sha256(data).hexdigest() == digest
        if part in ['source','target']:
            own = 'ac' if part=='source' else 'bc'
            side = 'right' if part=='source' else 'left'
            marker = f'<span class="page-marker" data-image-name="002"><span class="page-number">1</span><img src="/img/settings/page_{side}.svg" /></span>'
            needle = f'<a class="span_c sync sync-single" id="{own}_00020"'.encode()
            assert data.count(needle)==1
            data = data.replace(needle, marker.encode()+needle)
        files['v1-v2-preview/'+part+'.xhtml'] = data
    for role,version in [('source','v1'),('target','v2')]:
        entries=[]
        for number in [1,2]:
            name=f'reader_demo_{role}_{number}.png'
            files[version+'/'+name]=(lane.ROOT/f'ops/local-lane/reader-navigation-images/{role}-{number}.png').read_bytes()
            entries.append({'big':f'/uploads/lane_fixture/reader_fixture/{version}/{name}'})
        files[f'{version}/images_{role}_lane_fixture--reader_fixture--v1-v2-preview.json']=(json.dumps(entries)+'\n').encode()
    assert all(not (mirror/relative).exists() and not (mirror/relative).is_symlink() for relative in files), 'Existing fixture file; no overwrite allowed'
    directories=['v1-v2-preview','v1','v2']
    created=[name for name in directories if not (mirror/name).exists()]
    for name in directories:
        assert not (mirror/name).is_symlink()
    backup = lane.ROOT/'.lane/reader-navigation-recovery'
    backup.mkdir(mode=0o700,exist_ok=True)
    assert backup.resolve()==backup
    # Retain a nonempty full local SQL capture; restore below never replays it.
    dump=lane.compose('exec','-T','mariadb','sh','-c','exec mariadb-dump --single-transaction --skip-lock-tables -uroot --password="$MARIADB_ROOT_PASSWORD" variance_lane')
    assert 'CREATE TABLE' in dump and 'Dump completed' in dump
    dump_path=backup/('before-'+hashlib.sha256(dump.encode()).hexdigest()[:16]+'.sql')
    with dump_path.open('x') as output: output.write(dump)
    dump_path.chmod(0o600)
    receipt={'state':'preparing','files':{r:hashlib.sha256(b).hexdigest() for r,b in files.items()},
             'createdDirectories':created,'databaseCaptureSha256':hashlib.sha256(dump.encode()).hexdigest()}
    receipt_path.write_text(json.dumps(receipt,indent=2)+'\n')
    for name in created: (mirror/name).mkdir()
    for relative,data in files.items():
        with (mirror/relative).open('xb') as output: output.write(data)
    receipt['database']=database('apply')
    assert all(hashlib.sha256((mirror/r).read_bytes()).hexdigest()==h for r,h in receipt['files'].items())
    database('verify',receipt['database']['databaseSha256'])
    receipt['state']='prepared'
    receipt_path.write_text(json.dumps(receipt,indent=2)+'\n')
    print(json.dumps({'state':'prepared','files':len(files),'databaseRows':3,'databaseCapture':'retained privately'}))


if __name__ == '__main__': main()

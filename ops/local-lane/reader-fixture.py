#!/usr/bin/env python3
"""Qualify only the original synthetic reader mirror; retain exact recovery bytes."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import lane


def original(part):
    return ('<div><p id="'+part+'-1">Synthetic '+part+' — reader-refactor — texte français.</p></div>').encode()


def fixtures():
    result = {'d': b'', 'i': b'', 's': b'', 'r': '<li><a class="sync sync-twice" id="lbr_00000" href="#ac_00000,#bc_00020" data-tags="">promenade → voyage</a></li>'.encode()}
    for role, own, other in [('source', 'ac', 'bc'), ('target', 'bc', 'ac')]:
        text = ['<span>Synthetic '+role+' — reader-refactor — texte français.</span><br/><br/>']
        side = 'right' if role == 'source' else 'left'
        text += ['<span class="page-marker" data-image-name="001"><span class="page-number">1</span><img src="/img/settings/page_'+side+'.svg" /></span>']
        for i in range(40):
            target = 20 if role == 'source' and i == 0 else (0 if role == 'target' and i == 20 else i)
            sentence = ('Première édition : la promenade commence au bord du lac.' if role == 'source' else 'Version remaniée : le voyage commence à la gare.')
            text += [f'<a class="span_c sync sync-single" id="{own}_{i:05d}" href="#{other}_{target:05d}" data-tags="">{sentence}</a> ',
                     'Ce passage de démonstration permet de comparer deux textes distincts, de suivre leurs repères et de vérifier la lecture au clavier. ',
                     '<em>Le texte conserve ses italiques</em> et ses appels<sup>2</sup>.<br/><br/>']
        result[role] = ''.join(text).encode()
    return result


def main():
    parser = argparse.ArgumentParser()
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument('--apply', action='store_true')
    action.add_argument('--restore', action='store_true')
    args = parser.parse_args()
    lane.validate()
    assert lane.META['lane'] == 'reader-refactor'
    assert (lane.ROOT/'.lane/storage/app/private/lane-identity.txt').read_text() == 'reader-refactor'
    guard = "require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); if(config('app.env')!=='local'||config('database.connections.mysql.host')!=='mariadb'||config('database.connections.mysql.database')!=='variance_lane')exit(41); echo json_encode(['users'=>Illuminate\\Support\\Facades\\DB::table('users')->count(),'fixture'=>Illuminate\\Support\\Facades\\DB::table('comparisons as c')->join('versions as s','s.id','=','c.source_id')->join('versions as t','t.id','=','c.target_id')->join('works as w','w.id','=','s.work_id')->join('authors as a','a.id','=','w.author_id')->where('a.folder','lane_fixture')->where('w.folder','reader_fixture')->where('c.folder','v1-v2')->where('s.folder','v1')->where('t.folder','v2')->whereColumn('t.work_id','w.id')->count()]);"
    check = json.loads(lane.compose('exec','-T','laravel','php','-r',guard))
    assert check == {'users':0,'fixture':1}, 'Unexpected local fixture identity'
    directory = lane.ROOT/'.lane/uploads/lane_fixture/reader_fixture/v1-v2'
    assert directory.resolve() == directory and directory.is_dir()
    backup = lane.ROOT/'.lane/reader-preview-fixture-backup'
    prepared = fixtures()
    previous = {part: original(part) for part in prepared}
    current = {}
    for part in prepared:
        file = directory/(part+'.xhtml')
        assert file.resolve() == file and file.is_file()
        current[part] = file.read_bytes()
    desired = previous if args.restore else prepared
    assert current in (previous, prepared), 'Unexpected fixture drift; no files changed'
    if backup.exists():
        assert backup.resolve() == backup and backup.is_dir()
        assert all((backup/(part+'.xhtml')).resolve() == backup/(part+'.xhtml') and (backup/(part+'.xhtml')).read_bytes() == data for part,data in previous.items()), 'Recovery drift'
    else:
        assert args.apply and current == previous, 'Missing recovery'
        backup.mkdir(mode=0o700)
        for part,data in previous.items():
            with (backup/(part+'.xhtml')).open('xb') as output: output.write(data)
    changed = current != desired
    if changed:
        for part,data in desired.items():
            temporary = directory/(part+'.xhtml.preview-tmp')
            with temporary.open('xb') as output: output.write(data)
            os.replace(temporary,directory/(part+'.xhtml'))
    assert all((directory/(part+'.xhtml')).read_bytes() == data for part,data in desired.items()), 'Fixture verification failed'
    state = {'state':'restored' if args.restore else 'prepared','databaseChanged':False,
             'filesChanged':changed,
             'recovery':'.lane/reader-preview-fixture-backup',
             'sha256':{part:hashlib.sha256(data).hexdigest() for part,data in desired.items()}}
    (lane.ROOT/'.lane/reader-preview-fixture.json').write_text(json.dumps(state,indent=2)+'\n')
    print(json.dumps(state,indent=2))


if __name__ == '__main__':
    main()

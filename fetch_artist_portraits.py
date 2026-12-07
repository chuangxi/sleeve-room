#!/usr/bin/env python3
"""Cache NetEase portraits; use optional cwebp to normalize and compress them."""
from concurrent.futures import ThreadPoolExecutor
import argparse
import json
from pathlib import Path
import re
import shutil
import subprocess
from urllib.request import Request, urlopen
from urllib.parse import urlparse, parse_qsl, urlencode, urlunparse
ROOT=Path(__file__).resolve().parent

def fetch_artist(item):
 id,name=item
 request=Request(f'https://music.163.com/api/artist/{id}',headers={'Referer':'https://music.163.com/','User-Agent':'Mozilla/5.0'})
 with urlopen(request,timeout=25) as response:payload=json.load(response)
 artist=payload.get('artist') or {};image=artist.get('img1v1Url') or artist.get('picUrl')
 if not image or str(artist.get('id'))!=id:raise ValueError(f'No verified portrait for {name}')
 return id,dict(name=artist['name'],avatar=image.replace('http://','https://',1),url=f'https://music.163.com/#/artist?id={id}',source=f'https://music.163.com/api/artist/{id}')

def download_portrait(id, record):
 record=dict(record)
 remote=record.get('remoteAvatar') or record['avatar']
 parsed=urlparse(remote)
 if parsed.scheme!='https' or not re.fullmatch(r'p[1-9]\.music\.126\.net',parsed.hostname or ''):raise ValueError('Unexpected portrait host')
 params=dict(parse_qsl(parsed.query));params['param']='600y600'
 download_url=urlunparse(parsed._replace(query=urlencode(params)))
 request=Request(download_url,headers={'Referer':'https://music.163.com/','User-Agent':'Mozilla/5.0'})
 with urlopen(request,timeout=25) as response:data=response.read(12*1024*1024+1)
 if len(data)>12*1024*1024:raise ValueError('Portrait is too large')
 if data.startswith(b'\xff\xd8\xff'):extension='jpg'
 elif data.startswith(b'\x89PNG\r\n\x1a\n'):extension='png'
 elif data[:6] in (b'GIF87a',b'GIF89a'):extension='gif'
 elif data.startswith(b'RIFF') and data[8:12]==b'WEBP':extension='webp'
 else:raise ValueError('Unsupported image response')
 relative=f'covers/artist-{id}.{extension}'
 (ROOT/relative).write_bytes(data)
 encoder=shutil.which('cwebp')
 if encoder:
  optimized=f'covers/artist-{id}.webp'
  subprocess.run([encoder,'-quiet','-q','85','-resize','600','600',str(ROOT/relative),'-o',str(ROOT/optimized)],check=True)
  if relative!=optimized:(ROOT/relative).unlink()
  relative=optimized
 record['remoteAvatar']=remote;record['downloadUrl']=download_url;record['avatar']=relative
 return id,record

def main():
 parser=argparse.ArgumentParser();parser.add_argument('--download-only',action='store_true',help='Download the already verified portrait URLs');args=parser.parse_args()
 albums=json.loads((ROOT/'scrobble_shelf.json').read_text());people={}
 for album in albums:
  match=re.search(r'id=(\d+)',album.get('artistUrl') or '')
  if match:people[match.group(1)]=album['artist']
 target=ROOT/'static/artist-portraits.json';result=json.loads(target.read_text()) if target.exists() else {};failures=[]
 with ThreadPoolExecutor(max_workers=3) as pool:
  def refresh(id,name):
   artist_id,record=(id,result[id]) if args.download_only and id in result else fetch_artist((id,name))
   return download_portrait(artist_id,record)
  futures=[(name,pool.submit(refresh,id,name)) for id,name in people.items()]
  for name,future in futures:
   try:id,record=future.result();result[id]=record;print(name,record['avatar'])
   except Exception as error:failures.append(name);print(name,type(error).__name__)
 text=json.dumps(result,ensure_ascii=False,indent=2);target.write_text(text+'\n');(ROOT/'static/artist-portraits.js').write_text('window.ARTIST_PORTRAITS = '+text+';\n')
 print(f'{len(people)-len(failures)}/{len(people)} portraits refreshed.')
 if failures:raise SystemExit(1)
if __name__=='__main__':main()

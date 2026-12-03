"""Alternating baseline/current FPM, private cache namespaces, Atlas read-only.

Frozen baseline code is under /tmp/ss-cold-baseline, without copying .env.
"""
import argparse,json,re,uuid,hashlib
from html.parser import HTMLParser
from tests.perf_goiy_fcgi import request,report,session,merge_cookies

class VisibleFacts(HTMLParser):
 def __init__(self,home=False):
  super().__init__();self.hidden=0;self.facts=[];self.excluded=0;self.home=home
 def handle_starttag(self,tag,attrs):
  void=tag in ('area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr')
  if self.excluded:
   if not void:self.excluded+=1
   return
  if self.home and set(dict(attrs).get('class','').split()) & {'home-category-visual-grid','home-brand-visual-grid'}:
   self.excluded=1;return
  if tag in ('script','style'):self.hidden+=1
  if self.hidden:return
  for key,value in attrs:
   if key in ('data-product-id','data-product-sku','data-price','data-stock','aria-disabled') or (tag=='img' and key in ('src','data-src')):
    self.facts.append((tag,key,value))
 def handle_endtag(self,tag):
  if self.excluded:self.excluded-=1;return
  if tag in ('script','style'):self.hidden=max(0,self.hidden-1)
 def handle_data(self,data):
  if not self.hidden and not self.excluded and data.strip():self.facts.append(('text',' '.join(data.split())))

def fingerprint(body,route=''):
 # Home intentionally chooses a fresh random category/brand window per request.
 # Those two windows are checked separately, not falsely asserted byte-identical.
 parser=VisibleFacts(home=route=='home');parser.feed(body.decode('utf-8'))
 if len(parser.facts)<20:raise RuntimeError('Missing real page content')
 return hashlib.sha256(json.dumps(parser.facts,ensure_ascii=False).encode()).hexdigest()

if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--mode',choices=['atlas','local'],default='atlas');p.add_argument('--rounds',type=int,default=10);p.add_argument('--routes',default='goiy,home,tatca,chitiet');p.add_argument('--actor',choices=['guest','member'],default='guest');p.add_argument('--prewarm',action='store_true');p.add_argument('--native-pair',action='store_true');p.add_argument('--candidate-only',action='store_true');p.add_argument('--fresh-session',action='store_true');a=p.parse_args()
 if not 1<=a.rounds<=20:raise ValueError('Bounded sequential audit only')
 if a.actor!='guest' and a.mode!='local':raise ValueError('Synthetic members must remain local')
 if a.candidate_only and not a.native_pair:raise ValueError('Same-source prewarm comparison requires frozen candidate')
 batch='cc-'+uuid.uuid4().hex[:8];rows=[]
 cookies={v:session(a.actor,batch+'-init-'+v) if a.mode=='local' else '' for v in ['before','after']}
 for n in range(a.rounds):
  for route in a.routes.split(','):
   if route not in ['goiy','home','tatca','chitiet','hoso']:raise ValueError('Unsupported audit route')
   q='r='+route+('&id=506' if route=='chitiet' else '')
   for v in (['before','after'] if n%2==0 else ['after','before']):
    case=f'{batch}-{n}-{route}-{v}'
    if a.fresh_session and a.mode=='local':cookies[v]=session(a.actor,case+'-init')
    priming=None
    if a.prewarm and v=='after':
     pre,body,_=request('__cold_metadata_prewarm=1',case,mode=a.mode,snapshot='candidate' if a.native_pair else None)
     if pre['status']!=200:raise RuntimeError('Metadata warmup failed')
     priming=json.loads(body)
     priming['request_ms']=pre['total_ms']
     if priming['db_mode']!=a.mode:raise RuntimeError('Wrong warmup dataset')
    for state in ['cold','warm']:
     source='candidate' if a.candidate_only or (v=='after' and a.native_pair) else 'baseline' if v=='before' else None
     r,b,c=request(q,case,mode=a.mode,cookie=cookies[v],snapshot=source)
     cookies[v]=merge_cookies(cookies[v],c)
     t=report(q,case,a.mode) if r['status']==200 else None
     if b'<b>Fatal error</b>' in b or (t is not None and not t.get('spans')):raise RuntimeError('Invalid profiling response; no benchmark claim permitted')
     if t and (t['db_mode']!=a.mode or t['authenticated']!=(a.actor!='guest')):raise RuntimeError('Mode/identity mismatch')
     # Compare rendered text (including prices/stock) and image/product attributes,
     # excluding scripts/nonces. Persist hashes, never personal HTML.
     rows.append(dict(round=n,route=route,variant=v,state=('metadata-primed' if priming and state=='cold' else state),actor=a.actor,source=source,fresh_session=a.fresh_session,response=r,server=t,priming=priming,facts_hash=fingerprint(b,route) if r['status']==200 else None))
 print(json.dumps(rows,ensure_ascii=False))

"""Bounded local-only alternating A/B. No path to Atlas mode in this suite."""
import json,uuid
from tests.perf_goiy_fcgi import request,report,session,merge_cookies
from tests.perf_cold_pages import fingerprint

def main():
 rows=[];batch='cc-final-'+uuid.uuid4().hex[:6]
 actors={'guest':['r=home','r=tatca','r=tatca&q=serum','r=chitiet&id=506','r=goiy','r=home_routine&skin=da_dau','auth=login','auth=register'],
         'member':['r=home','r=chitiet&id=506','r=goiy','r=hoso','r=giohang'],
         'admin':['r=admin_dashboard','r=admin_sp']}
 for n in range(10):
  for actor,queries in actors.items():
   for index,q in enumerate(queries):
    for variant in (['before','after'] if n%2==0 else ['after','before']):
     case=f'{batch}-{n}-{actor}-{index}-{variant}'
     cookie=session(actor,case+'-init') if actor!='guest' else ''
     for state in ['cold','warm']:
      r,b,c=request(q,case,mode='local',cookie=cookie,snapshot='final-'+variant)
      cookie=merge_cookies(cookie,c)
      t=report(q,case,'local') if r['status']==200 else None
      if b'<b>Fatal error</b>' in b:raise RuntimeError('Invalid HTML')
      if t and (t['db_mode']!='local' or t['authenticated']!=(actor!='guest')):raise RuntimeError('Target/actor mismatch')
      if q.startswith('r=home_routine'):
       try:
        facts=json.dumps(json.loads(b),sort_keys=True,ensure_ascii=False)
        digest=__import__('hashlib').sha256(facts.encode()).hexdigest()
       except ValueError:
        if b'data-routine-empty' in b:
         digest=__import__('hashlib').sha256(b'data-routine-empty').hexdigest()
        else:digest=fingerprint(b)
      else:digest=fingerprint(b,'home' if q=='r=home' else '') if r['status']==200 else None
      rows.append(dict(round=n,route=q,variant=variant,state=state,actor=actor,response=r,server=t,content_state='routine-empty' if b'data-routine-empty' in b else 'content',facts_hash=digest))
 print(json.dumps(rows,ensure_ascii=False))

if __name__=='__main__':main()

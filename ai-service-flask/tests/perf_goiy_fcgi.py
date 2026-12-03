"""Read-only FPM measurements from the existing Docker network, no secret output.

Direct FastCGI reaches the existing 20-child pool. Load tests are forced to local
Mongo; they do not stress Atlas or add a new PHP/Redis service. Synthetic session
initialization is trusted test scaffolding; real AccountAccess still runs.
"""
from __future__ import annotations
import argparse
import concurrent.futures
import json
import re
import socket
import struct
import time
import uuid
from urllib.parse import urlencode


def _length(n):
    return bytes([n]) if n < 128 else struct.pack("!I", n | 0x80000000)


def request(query, case, *, mode="local", cookie="", partition=None, light=False, actor=None, baseline=False, snapshot=None, revalidate=False):
    if mode not in ("local", "atlas") or not re.fullmatch("[a-z0-9-]{1,70}", case):
        raise ValueError("Invalid audit target")
    params = {"GATEWAY_INTERFACE":"CGI/1.1","SERVER_PROTOCOL":"HTTP/1.1","REQUEST_METHOD":"GET",
        "SCRIPT_FILENAME":"/var/www/html/tests/home_pipeline_profile.php","SCRIPT_NAME":"/index.php",
        "DOCUMENT_ROOT":"/var/www/html/public","QUERY_STRING":query,"REQUEST_URI":"/index.php?"+query,
        "HTTP_HOST":"localhost:8080","SERVER_NAME":"localhost","SERVER_PORT":"80","REMOTE_ADDR":"127.0.0.1",
        "SS_HOME_PROFILE_FCGI":"1","SS_STOREFRONT_PROFILE":"1","HTTP_X_HOME_AUDIT_CASE":case,"HTTP_PURPOSE":"prefetch"}
    if revalidate: params['PHP_VALUE']='opcache.revalidate_freq=0'
    if mode == "local":
        params.update(DB_MODE="local",DOCKER_USE_ATLAS="0",MONGO_URI="mongodb://mongodb:27017",MONGO_DB_NAME="skinsyntax",SS_GOIY_FIXTURE="1")
        if partition: params["SS_GOIY_CACHE_PARTITION"] = partition
        if actor: params["SS_GOIY_ACTOR"] = actor
    if baseline: snapshot='baseline'
    if snapshot is not None:
        if snapshot not in ('baseline','candidate','final-before','final-after'):raise ValueError('Invalid frozen source')
        root='/tmp/ss-'+snapshot if snapshot.startswith('final-') else '/tmp/ss-cold-'+snapshot
        params['SCRIPT_FILENAME']=root+'/backend/tests/home_pipeline_profile.php'
        params['SS_COLD_SNAPSHOT']=snapshot
    if light: params["SS_HOME_PROFILE_LIGHT"] = "1"
    if cookie: params["HTTP_COOKIE"] = cookie
    encoded = b"".join(_length(len(k.encode()))+_length(len(v.encode()))+k.encode()+v.encode() for k,v in params.items())
    start=time.perf_counter();ttfb=None;raw=b"";body=b"";headers=None;diagnostics=[]
    with socket.create_connection(("php-backend",9000),timeout=100) as sock:
        def send(kind,data): sock.sendall(struct.pack("!BBHHBB",1,kind,1,len(data),0,0)+data)
        def read(n):
            value=b""
            while len(value)<n:
                part=sock.recv(n-len(value))
                if not part: raise ConnectionError("Truncated FastCGI response")
                value+=part
            return value
        send(1,struct.pack("!HB5x",1,0));send(4,encoded);send(4,b"");send(5,b"")
        while True:
            _,kind,_,size,padding,_=struct.unpack("!BBHHBB",read(8));data=read(size)
            if padding: read(padding)
            if kind==3: break
            if kind==7:
                # Classifications only: never emit STDERR messages/connection strings.
                for tag in ('serverSelectionTimeoutMS','circuit breaker','Read-only home profiling refuses Mongo mutations','Uncaught','Undefined variable','Call to undefined method'):
                    if tag.encode() in data and tag not in diagnostics: diagnostics.append(tag)
                continue
            if kind!=6: continue
            if headers is None:
                raw+=data
                if b"\r\n\r\n" not in raw: continue
                head,data=raw.split(b"\r\n\r\n",1);headers=head.decode("latin1").split("\r\n");raw=b"";ttfb=(time.perf_counter()-start)*1000
            body+=data
    status=200;cookies=[];failure=None
    for h in headers or []:
        if h.lower().startswith("status:"): status=int(h.split(":",1)[1].strip().split()[0])
        if h.lower().startswith("set-cookie:"): cookies.append(h.split(":",1)[1].strip().split(";",1)[0])
        if h.lower().startswith('x-ss-failure:'):
            value=h.split(':',1)[1].strip()
            if re.fullmatch('[a-z-]{1,60}',value): failure=value
    result={"status":status,"ttfb_ms":round(ttfb or 0,3),"total_ms":round((time.perf_counter()-start)*1000,3),"bytes":len(body)}
    if diagnostics: result['diagnostics']=diagnostics
    if failure: result['failure']=failure
    return result,body,"; ".join(cookies)


def session(actor, case):
    response,body,cookie=request("__goiy_session_init=1",case,actor=actor)
    data=json.loads(body)
    if response["status"]!=200 or not data.get("ok") or data.get("actor")!=actor or not cookie:
        raise RuntimeError("Synthetic session initialization failed")
    return cookie


def merge_cookies(previous, incoming):
    jar={}
    for source in (previous,incoming):
        for part in source.split("; "):
            if "=" in part:
                key,value=part.split("=",1);jar[key]=value
    return "; ".join(key+"="+value for key,value in jar.items())


def report(query,case,mode):
    route=dict(__import__("urllib.parse",fromlist=["parse_qsl"]).parse_qsl(query)).get("r","home")
    if route=="home" and "home_sections_fragment=1" in query: route+="_sections"
    for _ in range(30):
        response,body,_=request(urlencode({"__home_profile_report__":1,"report_route":route}),case,mode=mode)
        if response["status"]==200:
            data=json.loads(body)
            if data.get("phase")=="final": return data
        time.sleep(.05)
    raise RuntimeError("Final trace missing")


def suite(args):
    rows=[];batch="gp-"+uuid.uuid4().hex[:8]
    actors=["guest"] if args.mode=="atlas" else ["guest","member","admin"]
    queries={"guest":["r=goiy","r=home","r=tatca","r=danhmuc","r=tatca&q=serum","r=chitiet&id=506","auth=login","auth=register","r=home_routine&skin=da_dau"],
        "member":["r=goiy","r=giohang","r=hoso"],"admin":["r=admin_dashboard","r=admin_sp"]}
    for actor in actors:
        cookie=session(actor,batch+"-init-"+actor) if args.mode=="local" else ""
        for index,query in enumerate(queries[actor]):
            case=batch+"-"+actor+"-"+str(index)
            for state in ("cold","warm"):
                response,_,newcookie=request(query,case,mode=args.mode,cookie=cookie)
                if newcookie: cookie=merge_cookies(cookie,newcookie)
                if response['status']>=500:
                    rows.append({'mode':args.mode,'actor':actor,'route':query,'state':state,'response':response,'server':None,'result':'FAIL'})
                    continue
                trace=report(query,case,args.mode)
                if trace.get("db_mode")!=args.mode: raise RuntimeError("Measured database mode mismatch")
                if trace.get("authenticated")!=(actor!="guest"): raise RuntimeError("Measured identity does not match actor")
                rows.append({"mode":args.mode,"actor":actor,"route":query,"state":state,"response":response,"server":trace})
    return rows


def load(args):
    if args.mode!="local": raise RuntimeError("Load tests may never target Atlas")
    rows=[];batch="gl-"+uuid.uuid4().hex[:8]
    for concurrency in (10,25,50):
        partition=batch+"-c"+str(concurrency)
        cookies=[session(args.actor,partition+"-init-"+str(i)) for i in range(concurrency)]
        for round_number in range(args.rounds):
            start=time.perf_counter()
            def one(i):
                case=partition+"-r"+str(round_number)+"-u"+str(i)
                try:
                    response,_,_=request("r=goiy",case,cookie=cookies[i],partition=partition,light=True)
                    return {"i":i,**response}
                except Exception as exc:
                    return {"i":i,"error_class":type(exc).__name__,"total_ms":round((time.perf_counter()-start)*1000,3)}
            with concurrent.futures.ThreadPoolExecutor(max_workers=concurrency) as pool: responses=list(pool.map(one,range(concurrency)))
            rows.append({"batch":batch,"actor":args.actor,"concurrency":concurrency,"round":round_number,"seconds":time.perf_counter()-start,"responses":responses})
            if sum(bool(x.get("error_class")) or x.get("status",0)>=500 for x in responses)>.2*concurrency:
                rows.append({"stopped":"error_rate_above_20_percent"});return rows
    return rows


if __name__=="__main__":
    parser=argparse.ArgumentParser();parser.add_argument("--mode",choices=["local","atlas"],default="local");parser.add_argument("--load",action="store_true");parser.add_argument("--actor",choices=["guest","member"],default="guest");parser.add_argument("--rounds",type=int,default=3)
    args=parser.parse_args();print(json.dumps(load(args) if args.load else suite(args),ensure_ascii=False))

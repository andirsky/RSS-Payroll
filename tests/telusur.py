"""Buka semua halaman yang tertaut untuk tiap peran dan laporkan yang gagal. Hanya GET."""
import re,sys,html,http.cookiejar,urllib.request as U,urllib.parse as P,time
B='http://localhost:8010'
for role in sys.argv[1:] or ['operasional','hr','keuangan','admin']:
    o=U.build_opener(U.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def ambil(u,d=None):
        t=time.time()
        try: r=o.open(u,d,timeout=120); b=r.read(); return r.status,r.headers.get('Content-Type',''),b,time.time()-t,r.url
        except U.HTTPError as e: return e.code,'text/html',e.read(),time.time()-t,u
    h=ambil(B+'/masuk')[2].decode(); tok=re.search(r'name="_token" value="([^"]+)"',h)[1]
    ambil(B+'/masuk/contoh',P.urlencode({'_token':tok,'role':role}).encode())
    antre=[B+'/']; sudah=set(); pola={}; gagal=0; lambat=[]
    while antre:
        u=antre.pop(0)
        if u in sudah: continue
        sudah.add(u); k=re.sub(r'\d+','#',P.urlsplit(u).path)+'?'+','.join(sorted(P.parse_qs(P.urlsplit(u).query)))
        if pola.get(k,0)>=4: continue
        pola[k]=pola.get(k,0)+1
        s,c,b,t,_=ambil(u)
        if t>1.5: lambat.append((round(t,1),u))
        if s!=200:
            gagal+=1; x=b.decode(errors='replace'); m=re.search(r'<title>(.*?)</title>',x,re.S); print(role,s,u.replace(B,''),'|',html.unescape(re.sub(r'\s+',' ',(re.search(r'<h1[^>]*>(.*?)</h1>',x,re.S) or m or [0,''])[1]))[:160]); continue
        if 'html' not in c: continue
        x=b.decode(errors='replace')
        for l in re.findall(r'(?:href|data-muat|src)="([^"]+)"',x):
            l=P.urljoin(u,html.unescape(l)).split('#')[0]
            if l.startswith(B) and not re.search(r'\.(css|js|png|ico|woff2)',l): antre.append(l)
    print(role,len(sudah),'tautan,',sum(pola.values()),'dibuka,',gagal,'gagal; lambat:',sorted(lambat,reverse=True)[:6])

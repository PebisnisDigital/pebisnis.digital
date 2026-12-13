#!/usr/bin/env python3
"""Build private Original catalog bundle. No source write calls."""
import os, sys, json, hashlib, pathlib, urllib.request, urllib.parse, subprocess
PROJECT = "hufndpzanstcsvqdixgp"
LIMIT = 20 * 1024 * 1024
SQL = pathlib.Path(__file__).with_name("export-original.sql")
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        raise RuntimeError("Redirect refused")
def digest(b): return hashlib.sha256(b).hexdigest()
def source_rows():
    env = os.environ.copy()
    env["PGOPTIONS"] = "-c default_transaction_read_only=on -c statement_timeout=60000"
    # PGHOST/PGDATABASE/PGUSER/PGPASSFILE supplied securely by operator.
    env["PGSSLMODE"] = "verify-full"
    p = subprocess.run(["psql","-X","-qAt","-v","ON_ERROR_STOP=1","-f",str(SQL)],env=env,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,check=True,timeout=90)
    return json.loads(p.stdout)
def validate(rows):
    if not isinstance(rows,list) or len(rows)!=365 or sorted(r["episode"] for r in rows)!=list(range(1,366)):
        raise ValueError("Incomplete or duplicate episodes")
    if len({r["source_workspace_id"] for r in rows})!=1: raise ValueError("Multiple workspaces")
    for r in rows:
        if not isinstance(r["parts"],list) or not r["parts"] or not all(isinstance(p,str) and p.strip() for p in r["parts"]): raise ValueError("Invalid text")
        if r["pillar"] not in ("PIKIR","PRODUK","SISTEM","PEMBELI") or not r["title"]: raise ValueError("Invalid metadata")
        path=r["image_path"]
        if not isinstance(path,str) or not path or any(p in ("",".","..") for p in path.split("/")): raise ValueError("Invalid object path")
def main():
    if len(sys.argv)!=2 or os.environ.get("BP_SOURCE_PROJECT")!=PROJECT: raise ValueError("Confirm source and provide private output directory")
    root=pathlib.Path(sys.argv[1]).resolve()
    repo=pathlib.Path(__file__).resolve().parents[2]
    if root==repo or repo in root.parents: raise ValueError("Output must be outside repository")
    key=os.environ["BP_SOURCE_STORAGE_API_KEY"]; jwt=os.environ["BP_SOURCE_STORAGE_JWT"]
    os.umask(0o077)
    rows=source_rows();validate(rows)
    root.mkdir(mode=0o700,parents=True,exist_ok=False); (root/"media").mkdir(mode=0o700)
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
    out=[]
    for r in rows:
        path=urllib.parse.quote(r["image_path"],safe="/")
        req=urllib.request.Request("https://"+PROJECT+".supabase.co/storage/v1/object/authenticated/channel-post-images/"+path,headers={"apikey":key,"Authorization":"Bearer "+jwt,"Cache-Control":"no-cache"},method="GET")
        with opener.open(req,timeout=30) as response: data=response.read(LIMIT+1)
        if not data or len(data)>LIMIT: raise ValueError("Invalid image size")
        if r.get("source_image_size") is not None and int(r["source_image_size"])!=len(data): raise ValueError("Source image size mismatch")
        sha=digest(data); dest=root/"media"/sha
        if not dest.exists(): dest.write_bytes(data)
        parts=json.dumps(r["parts"],ensure_ascii=False,separators=(",",":"))
        entry={k:v for k,v in r.items() if k!="parts"}
        entry.update(parts_json=parts,text_sha256=digest(parts.encode("utf-8")),media_sha256=sha,media_bytes=len(data))
        out.append(entry)
    if source_rows()!=rows: raise ValueError("Source metadata changed during export; discard incomplete bundle")
    manifest={"version":1,"source_project":PROJECT,"episodes":out}
    raw=json.dumps(manifest,ensure_ascii=False,separators=(",",":")).encode("utf-8")
    (root/"manifest.json").write_bytes(raw)
    (root/"manifest.sha256").write_text(digest(raw)+"\n",encoding="ascii")
    print("Bundle exported: 365 episodes; private files; validate with PHP importer before use.")
if __name__=="__main__":
    try: main()
    except Exception as e:
        print("Export stopped: "+type(e).__name__+"; no complete bundle is guaranteed.",file=sys.stderr)
        sys.exit(1)

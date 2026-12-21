"""Rebase the use-case split on the latest concurrently edited report."""
import hashlib
import json
import shutil
import sys

import build_split_report as build
from verify_split_report import content, FINAL

SNAPSHOT=build.ROOT/'KLTN_BaoCao_8Chuong_truoc_phan_ra_cap_nhat.docx'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


if __name__=='__main__':
    if '--apply' in sys.argv:
        result=content(FINAL)
        assert sha(build.TARGET)==sha(SNAPSHOT),'New concurrent changes detected.'
        shutil.copy2(FINAL,build.TARGET)
        assert sha(build.TARGET)==sha(FINAL)
        result.update(updated_target=str(build.TARGET),final_sha256=sha(FINAL),backup=str(SNAPSHOT))
        (build.ROOT/'final_validation.json').write_text(json.dumps(result,ensure_ascii=False,indent=2),encoding='utf-8')
        print(json.dumps(result,ensure_ascii=False),flush=True)
    else:
        if not SNAPSHOT.exists(): shutil.copy2(build.TARGET,SNAPSHOT)
        build.BACKUP=SNAPSHOT
        build.main()

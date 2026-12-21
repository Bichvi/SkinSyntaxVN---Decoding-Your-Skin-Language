"""Refresh the changed sequence pages after the final icon/spacing correction."""
import json
import subprocess
from pathlib import Path

QA=Path(__file__).resolve().parents[1]/'_qa'
manifest=json.loads((QA/'render_manifest.json').read_text(encoding='utf-8-sig'))
pages=json.loads((QA/'pagination.json').read_text(encoding='utf-8'))['starts']['sequence']
exe='C:/Program Files/WindowsApps/OpenAI.CodexPrimaryRuntime.v26-1123-915-0_26.1123.915.0_x64__3k8sg7r9htsxt/dependencies/native/poppler/Library/bin/pdftoppm.exe'
subprocess.run([exe,'-f',str(pages[0]['page']),'-l',str(pages[-1]['page']),'-scale-to','1500','-png',manifest['pdf'],str(QA/'pages/page')],check=True,capture_output=True)
print(f'Rendered {len(pages)} updated sequence pages',flush=True)

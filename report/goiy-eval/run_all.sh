#!/bin/sh
# Chạy lại toàn bộ thực nghiệm. Yêu cầu: Docker đang chạy container skinsyntax-php, Python 3 có numpy/scipy/matplotlib.
set -e
cd "$(dirname "$0")"
export MSYS_NO_PATHCONV=1
python make_profiles.py
docker exec skinsyntax-php mkdir -p /tmp/goiy-eval
for f in harness_bootstrap.php export_catalog.php run_system.php profiles.json; do docker cp "$f" skinsyntax-php:/tmp/goiy-eval/; done
# Bước 1 (chậm, đọc Atlas): chụp tập ứng viên. Bỏ qua nếu đã có catalog_snapshot.json và không muốn làm mới.
[ -f catalog_snapshot.json ] && [ -z "$REFRESH_CATALOG" ] || docker exec skinsyntax-php php /tmp/goiy-eval/export_catalog.php > catalog_snapshot.json
docker cp catalog_snapshot.json skinsyntax-php:/tmp/goiy-eval/
# Bước 2: chạy hệ thống thật cho 24 hồ sơ
docker exec skinsyntax-php php /tmp/goiy-eval/run_system.php /tmp/goiy-eval/profiles.json /tmp/goiy-eval/catalog_snapshot.json > results_system.json
# Bước 3: dán nhãn, baseline, độ đo, kiểm định, biểu đồ
python analyze.py

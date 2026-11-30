# -*- coding: utf-8 -*-
# Môi trường phát triển. Số liệu máy lấy bằng PowerShell; phiên bản runtime lấy từ composer.json,
# requirements*.txt, package.json, Dockerfile*, docker-compose*.yml. Đổi số bảng khi ghép vào chương.
H2("Môi trường phát triển")
H3("Môi trường phần cứng")
P("Nhóm phát triển và kiểm thử trên một máy tính xách tay chạy Windows 11. "
  "Bảng 5.1 ghi cấu hình máy. Card đồ họa rời hỗ trợ chạy các mô hình nhúng và dựng video khi thử nghiệm cục bộ; "
  "các dịch vụ AI trong Docker mặc định chạy bằng CPU.")
T("Bảng 5.1 Cấu hình phần cứng máy phát triển",
  ["Thành phần", "Thông số"],
  [["Bộ xử lý", "Intel Core i5-11400H 2,7 GHz, 6 nhân, 12 luồng"],
   ["Bộ nhớ", "24 GB RAM (23,8 GB khả dụng)"],
   ["Ổ lưu trữ", "SSD 512 GB (477 GB)"],
   ["Đồ họa", "NVIDIA GeForce RTX 3050 Laptop và Intel UHD Graphics"],
   ["Hệ điều hành", "Windows 11 Home Single Language 64 bit, bản 10.0.26300"]],
  [4.5, 11], size=11)

H3("Môi trường phần mềm và công cụ")
P("Mã nguồn được quản lý bằng Git và lưu trên GitHub. Các dịch vụ chạy bằng Docker Compose, riêng phần PHP có thể chạy thêm trên XAMPP khi lập trình. "
  "Cơ sở dữ liệu chính dùng MongoDB Atlas; công cụ quan sát dữ liệu gồm MongoDB Compass và Neo4j Browser. Bảng 5.2 liệt kê công cụ đã dùng.")
T("Bảng 5.2 Công cụ phát triển và kiểm thử",
  ["Công cụ", "Phiên bản", "Mục đích"],
  [["Git", "2.52.0", "Quản lý mã nguồn, nhánh và lịch sử thay đổi"],
   ["GitHub Actions", "Tệp quy trình deploy.yml", "Kiểm tra tự động khi đẩy mã và triển khai lên máy chủ"],
   ["Visual Studio Code", "1.139.1", "Soạn thảo mã PHP, Python, JavaScript"],
   ["Cursor", "Có cài trên máy", "Soạn thảo mã có hỗ trợ AI"],
   ["Docker Desktop", "4.34.3 (Docker Engine 27.2.0)", "Chạy các container theo docker-compose"],
   ["XAMPP (Apache)", "Apache 2.4.58, PHP 8.2.12", "Chạy máy chủ web PHP khi phát triển"],
   ["MongoDB Compass", "1.53.0", "Xem và kiểm tra dữ liệu trên MongoDB Atlas"],
   ["MongoDB Atlas CLI và MongoDB Tools", "Có cài trên máy", "Quản lý cụm Atlas, sao lưu và nhập xuất dữ liệu"],
   ["Neo4j Desktop 2 và Neo4j Browser", "Có cài trên máy", "Xem và truy vấn đồ thị tri thức bằng Cypher"],
   ["Trình duyệt Google Chrome", "158.0.8127.88", "Kiểm thử giao diện và Trung tâm quản trị"],
   ["Playwright", "Qua công cụ MCP của môi trường làm việc", "Kiểm thử luồng người dùng trên trình duyệt thật"],
   ["Composer", "2.9.8", "Quản lý thư viện PHP"],
   ["npm", "10.9.3", "Quản lý thư viện cho ứng dụng di động"]],
  [4.5, 4.6, 6.4], size=10)

H3("Nền tảng thực thi")
P("Phiên bản dưới đây lấy từ các tệp cấu hình của dự án. Phần PHP chạy bằng PHP 8.2 trong container php-fpm; các dịch vụ AI chạy bằng Python 3.11 trong container. "
  "Trên máy phát triển, Python là 3.12.5 và Node.js là 22.18.0. Bảng 5.3 liệt kê nền tảng và thư viện chính; cột phiên bản ghi thêm bản đang chạy thực tế, đọc trực tiếp trong các container ngày 27/11/2026.")
P("ChromaDB gồm hai phần tách rời: máy chủ vector chạy bằng ảnh chromadb/chroma 0.5.20, còn dịch vụ AI dùng thư viện chromadb 1.5.9 để kết nối qua HttpClient. "
  "Nhóm đã kiểm tra từ container dịch vụ AI: lệnh heartbeat trả về bình thường và đọc được các collection langchain, catalog_products_v1, products, nên hai phiên bản này hoạt động được với nhau. "
  "Về cổng vào, Nginx là reverse proxy nội bộ chuyển yêu cầu tới PHP và các dịch vụ AI, có mặt ở cả môi trường cục bộ lẫn triển khai; "
  "ở môi trường triển khai, Caddy đứng trước Nginx để nhận cổng 80/443 và tự cấp chứng chỉ HTTPS cho tên miền.")
T("Bảng 5.3 Nền tảng thực thi và thư viện chính",
  ["Thành phần", "Phiên bản", "Nguồn xác định"],
  [["PHP (container)", "8.2 (php:8.2-fpm-alpine; đang chạy 8.2.35), tiện ích mongodb, zip, mbstring, opcache", "Dockerfile.php"],
   ["Thư viện mongodb/mongodb", "^2.4.2 (cài 2.5.1)", "backend/composer.json, composer.lock"],
   ["Thư viện predis/predis", "^3.7 (cài 3.7.1)", "backend/composer.json, composer.lock"],
   ["Python (dịch vụ AI)", "3.11 (python:3.11-slim; đang chạy 3.11.18)", "Dockerfile.ai, Dockerfile.ai-idol, Dockerfile.ai-idol-agent"],
   ["Flask, Gunicorn, Gevent", "3.0.3, 23.0.0, 24.11.1", "ai-service-flask/requirements.txt"],
   ["ChromaDB (thư viện Python, phía client)", "1.5.9 (kết nối máy chủ qua HttpClient)", "ai-service-flask/requirements.txt"],
   ["LangChain, LangGraph", "langchain từ 0.3.7, langgraph từ 1.0 đến dưới 2", "ai-service-flask/requirements.txt"],
   ["Neo4j driver, RapidFuzz", "neo4j từ 5.20 đến dưới 6; rapidfuzz từ 3.9 đến dưới 4", "ai-service-flask/requirements.txt"],
   ["Mô hình nhúng và xếp hạng lại", "static-similarity-mrl-multilingual-v1; mmarco-mMiniLMv2-L12-H384-v1", "chatbot_service/model_config.py"],
   ["Mô hình ngôn ngữ lớn", "Groq openai/gpt-oss-120b (mặc định), Gemini 2.5 Flash, OpenAI làm phương án cuối", "chatbot_service/llm_pool.py"],
   ["Syna AutoStudio", "Flask từ 3.0 đến dưới 4, Celery từ 5.4, Groq SDK, edge-tts, piper-tts, FFmpeg", "ai-idol-service/requirements.txt, Dockerfile.ai-idol"],
   ["Hội đồng kịch bản", "CrewAI 1.15.21", "ai-idol-agent-service/requirements.txt"],
   ["MongoDB", "Atlas (đám mây); bản mongo:7 (7.0.40) cho môi trường cục bộ", "docker-compose.local.yml"],
   ["Neo4j", "5.26 Community (đang chạy 5.26.32)", "docker-compose.local.yml"],
   ["ChromaDB (máy chủ vector)", "chromadb/chroma 0.5.20", "docker-compose.local.yml"],
   ["Redis", "7 (redis:7-alpine; đang chạy 7.4.11)", "docker-compose.local.yml"],
   ["Nginx", "1.27 (nginx:1.27-alpine), reverse proxy nội bộ ở cả hai môi trường", "docker-compose.yml, docker-compose.local.yml"],
   ["Caddy", "2.8 (caddy:2.8-alpine), đứng trước Nginx, nhận cổng 80/443 và cấp HTTPS ở môi trường triển khai", "docker-compose.prod.yml"],
   ["Ứng dụng di động", "Expo 54, React 19.1, React Native 0.81.5, TypeScript 5.9", "mobile/package.json"]],
  [4.2, 6.3, 5], size=10)

const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
  path.resolve(__dirname, '../../../frontend/public/assets/js/last-used-login.js'),
  'utf8'
);

let passed = 0;
let failed = 0;

function check(name, condition) {
  console.log(`${condition ? 'PASS' : 'FAIL'} ${name}`);
  condition ? passed++ : failed++;
}

function run({ successfulMethod = null, storedMethod = null, storageThrows = false } = {}) {
  const values = new Map();
  if (storedMethod !== null) values.set('skinsyntax:lastUsedLoginMethod', storedMethod);

  const options = ['google', 'facebook', 'email'].map((method) => {
    const badge = { hidden: false };
    return {
      method,
      badge,
      getAttribute: (name) => (name === 'data-login-method' ? method : null),
      querySelector: (selector) => (selector === '[data-last-used-badge]' ? badge : null),
    };
  });

  const localStorage = {
    getItem(key) {
      if (storageThrows) throw new Error('storage unavailable');
      return values.has(key) ? values.get(key) : null;
    },
    setItem(key, value) {
      if (storageThrows) throw new Error('storage unavailable');
      values.set(key, value);
    },
  };

  vm.runInNewContext(source, {
    window: { SkinSyntaxLastUsedLogin: { successfulMethod }, localStorage },
    document: { querySelectorAll: () => options },
  });

  return { values, options };
}

let result = run();
check('không có lịch sử thì ẩn toàn bộ badge', result.options.every((option) => option.badge.hidden));

result = run({ storedMethod: 'facebook' });
check('hiển thị badge Facebook đã lưu', result.options.find((option) => option.method === 'facebook').badge.hidden === false);
check('chỉ hiển thị một badge', result.options.filter((option) => option.badge.hidden === false).length === 1);

result = run({ successfulMethod: 'email', storedMethod: 'google' });
check('xác thực thành công cập nhật localStorage', result.values.get('skinsyntax:lastUsedLoginMethod') === 'email');
check('badge chuyển sang Email/Mật khẩu', result.options.find((option) => option.method === 'email').badge.hidden === false);

result = run({ successfulMethod: 'password', storedMethod: 'google' });
check('bỏ qua success signal không hợp lệ', result.values.get('skinsyntax:lastUsedLoginMethod') === 'google');

result = run({ successfulMethod: 'google', storageThrows: true });
check('localStorage bị chặn không làm hỏng form', result.options.every((option) => option.badge.hidden));

console.log(`\n${passed} passed, ${failed} failed`);
process.exit(failed > 0 ? 1 : 0);

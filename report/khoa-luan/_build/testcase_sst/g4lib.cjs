const L = require('./lib.cjs');
async function sess(email) {
  const s = await L.open();
  const r = await L.login(s.page, email);
  s.login = r;
  return s;
}
module.exports = { L, sess };

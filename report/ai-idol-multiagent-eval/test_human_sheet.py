import random
import unittest

import human_sheet as hs

KEY = {"SP01": {"P": "A_single", "Q": "B2_council", "pid": "1"},
       "SP02": {"P": "B2_council", "Q": "A_single", "pid": "2"}}


def row(code, p, q, pref):
    r = {"ma_phieu": code, "ban_thich_hon": pref}
    for k, _ in hs.CRIT:
        r[f"P_{k}"] = str(p)
        r[f"Q_{k}"] = str(q)
    return r


class HumanSheetTests(unittest.TestCase):
    def test_decode_maps_labels_to_arms(self):
        d = hs.decode_rater([row("SP01", 4, 2, "P"), row("SP02", 4, 2, "Hoa"), row("XX", 1, 1, "P")], KEY)
        self.assertEqual(set(d), {"SP01", "SP02"})
        self.assertEqual(d["SP01"]["pref"], "A_single")
        self.assertEqual(d["SP01"]["scores"]["B2_council"]["chinh_xac"], 2.0)
        self.assertEqual(d["SP02"]["pref"], "tie")
        self.assertEqual(d["SP02"]["scores"]["B2_council"]["tu_nhien"], 4.0)

    def test_invalid_scores_dropped(self):
        d = hs.decode_rater([row("SP01", 9, "", "")], KEY)
        self.assertEqual(d["SP01"]["scores"]["A_single"], {})
        self.assertIsNone(d["SP01"]["pref"])

    def test_agreement(self):
        a = hs.decode_rater([row("SP01", 3, 3, "P"), row("SP02", 3, 3, "P")], KEY)
        b = hs.decode_rater([row("SP01", 3, 3, "P"), row("SP02", 3, 3, "Q")], KEY)
        r = hs.agreement([a, b])[0]
        self.assertEqual((r["n"], r["agree"]), (2, 1))

    def test_build_is_deterministic_and_blind(self):
        items = [{"pid": i, "snapshot": {"name": f"n{i}"}} for i in range(12)]
        r1, k1 = hs.build_key_and_rows(items, random.Random(hs.SEED), lambda p, a: f"{p}-{a}")
        r2, k2 = hs.build_key_and_rows(items, random.Random(hs.SEED), lambda p, a: f"{p}-{a}")
        self.assertEqual(k1, k2)
        self.assertEqual(len(r1), 10)
        for r in r1:
            m = k1[r["ma_phieu"]]
            self.assertEqual({m["P"], m["Q"]}, {"A_single", "B2_council"})


if __name__ == "__main__":
    unittest.main()

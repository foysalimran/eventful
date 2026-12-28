"""Upgrade test: compare two _state.php pictures. Prints every difference and
exits 1 on a failure: TEC data changed, Eventful posts/terms/map rows created,
a migration started, the mode not TEC, or an Eventful cron hook added.
Option changes are listed for review. With a control run (the same steps,
"upgrading" to the same old zips), changes that also happen there come from
WordPress, The Events Calendar or the test, not the upgrade; they are listed
apart and never fail.
usage: _diff.py before.json after.json [control-before.json control-after.json]"""
import json, sys
a, b = (json.load(open(p)) for p in sys.argv[1:3])
ctl = set()
if len(sys.argv) == 5:
    ca, cb = (json.load(open(p)) for p in sys.argv[3:5])
    ctl = {k for k in set(ca["options"]) | set(cb["options"]) if ca["options"].get(k) != cb["options"].get(k)}
fail = 0
def bad(msg):
    global fail; fail += 1; print("FAIL " + msg)
oa, ob = a["options"], b["options"]
added = sorted(set(ob) - set(oa)); removed = sorted(set(oa) - set(ob))
changed = sorted(k for k in set(oa) & set(ob) if oa[k] != ob[k])
if ctl:
    print("options that change in the control run too (not the upgrade): " + (", ".join(sorted(k for k in added + changed + removed if k in ctl)) or "(none)"))
    added, changed, removed = ([k for k in l if k not in ctl] for l in (added, changed, removed))
print("options added by the upgrade:   " + (", ".join(added) or "(none)"))
print("options changed by the upgrade: " + (", ".join(changed) or "(none)"))
print("options removed by the upgrade: " + (", ".join(removed) or "(none)"))
for k in removed:
    if k.startswith(("eventful", "tribe", "tec_")): bad("option removed: " + k)
cron_added = sorted(set(b["cron"]) - set(a["cron"]))
print("cron hooks added: " + (", ".join(cron_added) or "(none)"))
for h in cron_added:
    if "eventful" in h: bad("Eventful cron hook added: " + h)
t_added = sorted(set(b["tables"]) - set(a["tables"]))
print("tables added: " + (", ".join(t_added) or "(none)"))
if a["posts"] != b["posts"]: bad("post counts changed: %s -> %s" % (a["posts"], b["posts"]))
else: print("post counts per type: unchanged " + json.dumps(b["posts"]))
tec_diff = [k for k in set(a["tec"]) | set(b["tec"]) if a["tec"].get(k) != b["tec"].get(k)]
if tec_diff: bad("The Events Calendar's data changed: " + ", ".join(sorted(tec_diff)))
else: print("TEC data: unchanged (%d parts)" % len(b["tec"]))
for k in ("tribe_events_calendar_options",):
    if k in changed: bad("TEC settings changed: " + k)
tec_opts = [k for k in changed + added + removed if k.startswith(("tribe", "tec_"))]
if tec_opts: bad("TEC options changed: " + ", ".join(tec_opts))
e = b["eventful"]
if e["posts"] or e["terms"] or e["map_rows"] > 0: bad("Eventful rows created: %s" % e)
else: print("Eventful posts/terms/map rows: none %s" % json.dumps({k: e[k] for k in ("posts", "terms", "map_rows")}))
inst = e.get("install") or {}
prov = inst.get("provider") if isinstance(inst, dict) else None
mig = inst.get("migration") if isinstance(inst, dict) else None
print("eventful_install: provider=%s status=%s migration=%s" % (prov, inst.get("status") if isinstance(inst, dict) else None, mig))
if prov != "tec": bad("mode after upgrade is %r, expected 'tec'" % prov)
if mig: bad("a migration state exists: %r" % mig)
sys.exit(1 if fail else 0)

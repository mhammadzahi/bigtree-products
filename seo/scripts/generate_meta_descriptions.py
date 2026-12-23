"""
Write an SEO meta description into every published WooCommerce product.

The site has no SEO plugin, so the text is stored in the product meta key
`_bigtree_meta_description` and printed in <head> by the Code Snippets snippet
in bigtree_meta_description_snippet.php (install that once).

Each description is built from data the product already has: name, collection,
category, brand, material (Composition), use (Features), plus a regional
phrase and a call to action, and is fitted to Google's ~160-character limit.
Choices are seeded by product id, so a re-run yields the same text and only
rewrites products whose description changed.

The shop (--shop) is a UAE-only retail store, so it gets its own wording: the
product with its collection, brand, construction, material, number of sizes
and starting price in AED, a key spec, and the delivery terms (free in Dubai,
shipped across the UAE). No regional lists or sample/quote calls to action.

Usage (--website is the default; --shop runs on shop.bigtree-group.com):
    python3 generate_meta_descriptions.py                  # dry run: writes meta_descriptions_preview.csv, no changes
    python3 generate_meta_descriptions.py --limit 300      # dry run on the first 300 products
    python3 generate_meta_descriptions.py --apply          # write to WooCommerce
    python3 generate_meta_descriptions.py --apply --ids 116892,68803
    python3 generate_meta_descriptions.py --shop           # dry run on the shop: meta_descriptions_preview_shop.csv
    python3 generate_meta_descriptions.py --shop --apply   # write to the shop

.env keys: website = WC_STORE_URL, WC_CONSUMER_KEY, WC_CONSUMER_SECRET (+ WP_SITE_URL,
WP_USERNAME, WP_APP_PASSWORD for private products' collections); shop = SHOP_WC_STORE_URL,
SHOP_WC_CONSUMER_KEY, SHOP_WC_CONSUMER_SECRET (+ optional SHOP_WP_USERNAME, SHOP_WP_APP_PASSWORD).
"""
import argparse
import csv
import html
import os
import random
import re
import sys
import time

import requests
from requests.auth import HTTPBasicAuth

META_KEY = "_bigtree_meta_description"
MAX_LEN = 158  # Google cuts snippets at ~155-160 characters
PER_PAGE = 100  # also the WooCommerce batch limit
UA = "Mozilla/5.0 (X11; Linux x86_64) bigtree-meta-descriptions"

# ==============================================================================
# 1. CONFIG
# ==============================================================================
def load_env(env_path=".env"):
    config = {}
    if not os.path.exists(env_path):
        sys.exit(f"[-] Error: {env_path} not found.")
    with open(env_path, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            key, val = line.split("=", 1)
            config[key.strip()] = val.strip().strip("'\"")
    return config

env = load_env(".env")
# Set by configure() for the chosen store.
STORE_URL = WC_API = WP_API = CK = CS = WP_USER = WP_PASS = None


def configure(target):
    """Point the script at the website (WC_* keys) or the shop (SHOP_WC_* keys)."""
    global STORE_URL, WC_API, WP_API, CK, CS, WP_USER, WP_PASS
    if target == "shop":
        STORE_URL = (env.get("SHOP_WC_STORE_URL") or "").rstrip("/")
        wp_url = STORE_URL
        CK, CS = env.get("SHOP_WC_CONSUMER_KEY"), env.get("SHOP_WC_CONSUMER_SECRET")
        # The website's Application Password does not work on the shop; collections
        # of published products are public, so none is needed unless given.
        WP_USER, WP_PASS = env.get("SHOP_WP_USERNAME"), env.get("SHOP_WP_APP_PASSWORD")
        names = "SHOP_WC_STORE_URL, SHOP_WC_CONSUMER_KEY, or SHOP_WC_CONSUMER_SECRET"
    else:
        STORE_URL = (env.get("WC_STORE_URL") or env.get("WP_SITE_URL") or "").rstrip("/")
        wp_url = (env.get("WP_SITE_URL") or STORE_URL).rstrip("/")
        CK, CS = env.get("WC_CONSUMER_KEY"), env.get("WC_CONSUMER_SECRET")
        WP_USER, WP_PASS = env.get("WP_USERNAME") or env.get("WP_USER"), env.get("WP_APP_PASSWORD")
        names = "WC_STORE_URL, WC_CONSUMER_KEY, or WC_CONSUMER_SECRET"
    if not STORE_URL or not CK or not CS:
        sys.exit(f"[-] Missing {names} in .env")
    WC_API = f"{STORE_URL}/wp-json/wc/v3"
    WP_API = f"{wp_url}/wp-json/wp/v2"

# ==============================================================================
# 2. WORDING
# ==============================================================================
# Families whose products are named by colourway ("612", "Mustard"), so the
# collection (or brand) is put in front: "Napoli 612". They get "Request samples".
COLOURWAY_TOPS = {"Fabrics", "Leathers", "Leather", "Wallcoverings", "Wall Covering", "Floor Coverings"}
# Tops whose noun is added to a bare leaf: "Woven" -> "Woven Fabrics".
FAMILY_SUFFIX = {"Fabrics": "Fabrics", "Leathers": "Leathers", "Wallcoverings": "Wallcoverings"}

MATERIAL_ABBR = {
    "pes": "polyester", "pl": "polyester", "r-pes": "recycled polyester", "co": "cotton",
    "li": "linen", "cv": "viscose", "pu": "polyurethane", "pa": "polyamide", "pan": "acrylic",
    "wo": "wool", "wv": "wool", "recycled pet": "recycled PET",
}
KEEP_UPPER = {"PVC", "PET", "MDF", "HPL", "LED"}

# Features attribute -> project words, in priority order.
USES = [("Hospitality", "hospitality"), ("Residential", "residential"), ("Contract", "contract"),
        ("Workplace", "workplace"), ("Workspace", "workplace"), ("Healthcare", "healthcare"),
        ("Marine (interior)", "marine")]
SPECS = [("Flame Retardant", "Flame retardant"), ("Outdoor", "Outdoor-ready"),
         ("Antibacterial", "Antibacterial"), ("Weather Resistance", "Weather resistant")]

# Sentence 1 identifies the product. [ ... ] segments are optional and are
# dropped when a value is missing or the text is too long.
IDENTITY = [
    "Specify {title}[ by {brand}][ from the {collection} collection] from our {range} range[ in {material}].",
    "{title}[ by {brand}][ from the {collection} collection]: {range}[ in {material}] from BigTree.",
    "Discover {title}[ by {brand}][ from the {collection} collection] in our {range} range[, in {material}].",
    "Source {title}[ by {brand}][ from the {collection} collection] from BigTree's {range} range[ in {material}].",
]
# Sentence 2 joins use and region: "Flame retardant, suited to hospitality
# and contract projects across the UAE, KSA & Egypt."
USE_REGION = [
    "[{spec}, ]{verb} {uses} projects across {region}.",
    "[{spec}, ]{verb} {uses} interiors in {region}.",
]
VERBS = ["for", "suited to", "specified for", "ideal for"]
NO_USE_REGION = ["Supplied across {region}.", "Delivered across {region}.", "Available across {region}."]
# Short regional lists: GCC hubs plus Egypt, Jordan, Iraq and Africa.
REGION = [
    "the UAE, KSA, Qatar & Egypt",
    "Dubai, Riyadh, Cairo & Amman",
    "the GCC, Egypt, Jordan & Iraq",
    "Dubai, Jeddah, Erbil & Baghdad",
    "the GCC, Kenya & South Africa",
    "the GCC, Egypt & East Africa",
    "Riyadh, Doha, Baghdad & Nairobi",
    "the UAE, KSA, Kuwait & Egypt",
]
REGION_SHORT = "the GCC & Africa"
CTA_MATERIAL = ["Request samples.", "Samples on request.", "Request samples & a quote."]
CTA_PRODUCT = ["Request a quote.", "Request a trade quote."]


# --shop: retail wording for shop.bigtree-group.com (UAE-only store with prices).
# Sentence 1 sells the product; sentence 2 is a spec (when any) and delivery.
SHOP_IDENTITY = [
    "Buy {title}[ by {brand}] online: [{construction} ]{noun}[ in {material}][, {sizes}][, from AED {price}].",
    "Shop {title}[ by {brand}]: [{construction} ]{noun}[ in {material}][, {sizes}][, from AED {price}].",
    "{title}[ by {brand}]: [{construction} ]{noun}[ in {material}][, {sizes}][, from AED {price}] at BigTree Shop.",
]
SHOP_DELIVERY = [
    "Free delivery in Dubai, shipped across the UAE.",
    "Delivered across the UAE, free within Dubai.",
    "Free Dubai delivery; UAE-wide shipping.",
]
SHOP_DELIVERY_SHORT = "Free Dubai delivery."
SHOP_SPECS = [("Antibacterial", "Washable & antibacterial"), ("Flame Retardant", "Flame retardant"),
              ("Weather Resistance", "Weather resistant"), ("Outdoor", "Indoor & outdoor")]


def clean(text):
    return re.sub(r"\s+", " ", html.unescape(text or "")).strip()


def render(template, values, drop=()):
    """Fill a template; an optional [segment] vanishes if a value it uses is empty or dropped."""
    def fill(text):
        return re.sub(r"{(\w+)}", lambda m: values.get(m.group(1), ""), text)

    def part(m):
        if m.group(2):  # a {placeholder} outside any segment
            return values.get(m.group(2), "")
        keys = re.findall(r"{(\w+)}", m.group(1))
        if any(k in drop or not values.get(k) for k in keys):
            return ""
        return fill(m.group(1))
    # One pass, so a value containing "{" or "[" is never re-read as a template.
    return re.sub(r"\[([^\]]*)\]|{(\w+)}", part, template)


def pick_material(attrs):
    for opt in attrs.get("Composition", []):
        v = clean(opt)
        mapped = MATERIAL_ABBR.get(v.lower(), v)
        if re.fullmatch(r"[A-Za-z][A-Za-z \-]{2,24}", mapped) and mapped.lower() not in ("n/a", "na", "none"):
            return " ".join(w if w.upper() in KEEP_UPPER else w.lower() for w in mapped.split())
    return ""


def join_words(words):
    return words[0] if len(words) == 1 else f"{', '.join(words[:-1])} and {words[-1]}"


def build_description(p, cat_paths, collection_name):
    rand = random.Random(p["id"])  # deterministic per product
    name = clean(p.get("name")) or "This product"
    attrs = {a["name"]: a.get("options", []) for a in p.get("attributes", [])}

    # Category: the deepest assigned path, e.g. ["Fabrics", "Woven"].
    paths = [cat_paths[c["id"]] for c in p.get("categories", []) if c["id"] in cat_paths]
    path = max(paths, key=len) if paths else []
    top = path[0] if path else ""
    if "Finishes" in path:
        i = path.index("Finishes")
        rng = f"{path[i + 1]} Finishes" if i + 1 < len(path) else "Finishes"
    elif path:
        leaf = path[-1]
        suffix = FAMILY_SUFFIX.get(top)
        if suffix and leaf != top and "&" not in leaf and suffix.lower().rstrip("s") not in leaf.lower():
            # "Woven" -> "Woven Fabrics", "Textiles" -> "Textile Wallcoverings"
            if leaf.endswith("s") and not leaf.endswith("ss"):
                leaf = leaf[:-1]
            rng = f"{leaf} {suffix}"
        else:
            rng = leaf
    else:
        rng = "Interiors"

    brands = [clean(b["name"]) for b in p.get("brands", [])]
    brand = brands[0] if brands else ""
    types = [clean(t).lower() for t in attrs.get("Type", [])]
    coll = re.sub(r"\s+Collection$", "", collection_name or "", flags=re.I).strip()
    colourway = top in COLOURWAY_TOPS or "Finishes" in path
    title = name
    if colourway and len(name.split()) <= 3:
        if coll and coll.lower() not in name.lower():
            title, coll = f"{coll} {name}", ""  # "612" -> "Napoli 612"
        elif not coll and brand and brand.lower() not in name.lower():
            title, brand = f"{brand} {name}", ""  # "44" -> "Tony Veludo 44"
    if coll and (coll.lower() in name.lower() or coll.lower() in (rng.lower(), brand.lower()) or coll.lower() in types):
        coll = ""

    feats = {clean(f) for f in attrs.get("Features", [])}
    uses = list(dict.fromkeys(w for f, w in USES if f in feats))[:2]
    spec = next((w for f, w in SPECS if f in feats), "")

    identity = rand.choice(IDENTITY)
    verbs = [v for v in VERBS if not (identity.startswith("Specify") and v.startswith("specified"))]
    values = {
        "title": title, "brand": brand, "collection": coll, "range": rng,
        "material": pick_material(attrs), "spec": spec, "verb": rand.choice(verbs),
    }
    use_tpl = rand.choice(USE_REGION)
    no_use_tpl = rand.choice(NO_USE_REGION)
    region = rand.choice(REGION)
    cta = rand.choice(CTA_MATERIAL if colourway else CTA_PRODUCT)

    def compose(drop, region, n_uses):
        v = {**values, "region": region, "uses": join_words(uses[:n_uses]) if uses[:n_uses] else ""}
        s2 = render(use_tpl if v["uses"] else no_use_tpl, v, drop)
        return " ".join([render(identity, v, drop), s2[0].upper() + s2[1:], cta])

    # Drop the least important parts until it fits.
    m, mc, mcs = {"material"}, {"material", "collection"}, {"material", "collection", "spec"}
    R, S = region, REGION_SHORT
    steps = [(set(), R, 2), (m, R, 2), (mc, R, 2), (mcs, R, 2), (mcs, R, 1),
             (mcs, S, 2), (mcs, S, 1), (mcs, S, 0), (mcs | {"brand"}, S, 0)]
    for drop, reg, n_uses in steps:
        text = compose(drop, reg, n_uses)
        if len(text) <= MAX_LEN:
            return text
    # Still too long: the product name itself is long; shorten it at a word.
    room = MAX_LEN - (len(text) - len(title)) - 1
    values["title"] = title[:max(room, 20)].rsplit(" ", 1)[0] + "…"
    return compose(*steps[-1])[:MAX_LEN]

def shop_noun(path, attrs):
    """What the product is, in a few words: "rug", "runner", "illuminated planter"."""
    joined = " / ".join(path).lower()
    if "ambient planters" in joined:
        return "illuminated planter"
    if "tree mounted" in joined:
        return "tree-mounted outdoor light"
    if "floor coverings" in joined or "rugs" in joined:
        return "runner" if attrs.get("Application") == ["Runner"] else "rug"
    leaf = path[-1] if path else "piece"
    return (leaf[:-1] if leaf.endswith("s") and not leaf.endswith("ss") else leaf).lower()


def build_description_shop(p, cat_paths, collection_name):
    """Retail meta description for the shop: product, specs, price from AED, UAE delivery."""
    rand = random.Random(p["id"])
    name = clean(p.get("name")) or "This product"
    attrs = {a["name"]: [clean(o) for o in a.get("options", [])] for a in p.get("attributes", [])}
    paths = [cat_paths[c["id"]] for c in p.get("categories", []) if c["id"] in cat_paths]
    path = max(paths, key=len) if paths else []

    brands = [clean(b["name"]) for b in p.get("brands", [])]
    brand = brands[0] if brands else ""
    coll = re.sub(r"\s+Collection$", "", collection_name or "", flags=re.I).strip()
    # Shop names are often only a colour or a finish ("Yellow", "Corten Steel"): lead with the collection.
    title = f"{coll} {name}" if coll and coll.lower() not in name.lower() else name
    if brand and brand.lower() in title.lower():
        brand = ""

    noun = shop_noun(path, attrs)
    types = [t for t in attrs.get("Type", []) if t.lower() not in noun and t.lower() not in ("planter", "n/a")]
    proper = {"brussels": "Brussels", "berber": "Berber", "decolan": "Decolan", "indo-nepalese": "Indo-Nepalese"}
    fix_case = lambda s: " ".join(proper.get(w.lower(), w) for w in s.split())
    construction = fix_case(types[0].lower()) if types else ""
    material = fix_case(pick_material(attrs))
    if material and material in construction:
        material = ""
    n_sizes = len([s for s in attrs.get("Size", []) if s])
    sizes = f"{n_sizes} sizes" if n_sizes > 1 else ""
    try:
        price = float(p.get("price") or 0)
    except ValueError:
        price = 0
    price_txt = f"{price:,.0f}" if price > 0 else ""

    feats = set(attrs.get("Features", []))
    spec = next((w for f, w in SHOP_SPECS if f in feats), "")
    values = {"title": title, "brand": brand, "noun": noun, "construction": construction,
              "material": material, "sizes": sizes, "price": price_txt}
    identity = rand.choice(SHOP_IDENTITY)
    delivery = rand.choice(SHOP_DELIVERY)

    def compose(drop, deliv, with_spec):
        s1 = render(identity, values, drop)
        s1 = re.sub(r"\s+([,.:])", r"\1", s1).replace(", .", ".").replace(" ,", ",")
        s1 = s1[0].upper() + s1[1:]
        return " ".join(x for x in (s1, f"{spec}." if spec and with_spec else "", deliv) if x)

    steps = [(set(), delivery, True), ({"material"}, delivery, True), ({"material"}, delivery, False),
             ({"material", "construction"}, delivery, False), ({"material", "construction", "sizes"}, delivery, False),
             ({"material", "construction", "sizes"}, SHOP_DELIVERY_SHORT, False),
             ({"material", "construction", "sizes", "brand"}, SHOP_DELIVERY_SHORT, False)]
    for drop, deliv, with_spec in steps:
        text = compose(drop, deliv, with_spec)
        if len(text) <= MAX_LEN:
            return text
    room = MAX_LEN - (len(text) - len(title)) - 1
    values["title"] = title[:max(room, 20)].rsplit(" ", 1)[0] + "…"
    return compose(*steps[-1])[:MAX_LEN]

# ==============================================================================
# 3. API
# ==============================================================================
def get_json(session, url, params, auth=None, tries=5):
    for attempt in range(1, tries + 1):
        try:
            r = session.get(url, params=params, auth=auth, timeout=60)
            if r.status_code == 400 and params.get("page", 1) > 1:
                return [], 0
            r.raise_for_status()
            return r.json(), int(r.headers.get("X-WP-TotalPages", 1))
        except requests.RequestException as e:
            if attempt == tries:
                raise
            print(f"    [!] {e} - retry {attempt}/{tries - 1} in {5 * attempt}s")
            time.sleep(5 * attempt)


def fetch_all(session, url, params, auth=None):
    out, page = [], 1
    while True:
        items, pages = get_json(session, url, {**params, "per_page": 100, "page": page}, auth)
        out += items
        if not items or page >= pages:
            return out
        page += 1


def load_category_paths(session, wc_auth):
    cats = {c["id"]: c for c in fetch_all(session, f"{WC_API}/products/categories", {"_fields": "id,name,parent", "orderby": "id"}, wc_auth)}
    paths = {}
    for cid in cats:
        path, cur, seen = [], cid, set()
        while cur in cats and cur not in seen:
            seen.add(cur)
            path.append(clean(cats[cur]["name"]))
            cur = cats[cur]["parent"]
        paths[cid] = list(reversed(path))
    return paths


def load_collections(session):
    terms = fetch_all(session, f"{WP_API}/collection", {"_fields": "id,name,parent", "orderby": "id"})
    return {t["id"]: t for t in terms}


def product_collections(session, ids, terms, wp_auth):
    """Leaf collection name per product id (the WC API does not return this taxonomy)."""
    data, _ = get_json(session, f"{WP_API}/product",
                       {"include": ",".join(map(str, ids)), "per_page": len(ids), "_fields": "id,collection"}, wp_auth)
    out = {}
    for row in data:
        tids = [t for t in row.get("collection", []) if t in terms]
        parents = {terms[t]["parent"] for t in tids}
        leaves = [t for t in tids if t not in parents] or tids
        if leaves:
            out[row["id"]] = clean(terms[leaves[0]]["name"])
    return out


def batch_update(session, updates, wc_auth, tries=4):
    for attempt in range(1, tries + 1):
        try:
            r = session.post(f"{WC_API}/products/batch", json={"update": updates}, auth=wc_auth, timeout=120)
            r.raise_for_status()
            return [u for u in r.json().get("update", []) if "error" in u]
        except requests.RequestException as e:
            if attempt == tries:
                raise
            print(f"    [!] batch failed ({e}) - retry {attempt}/{tries - 1} in {10 * attempt}s")
            time.sleep(10 * attempt)

# ==============================================================================
# 4. MAIN
# ==============================================================================
def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    store = ap.add_mutually_exclusive_group()
    store.add_argument("--website", action="store_true", help="run on bigtree-group.com (default)")
    store.add_argument("--shop", action="store_true", help="run on shop.bigtree-group.com (SHOP_WC_* keys)")
    ap.add_argument("--apply", action="store_true", help="write to WooCommerce (default: dry run)")
    ap.add_argument("--limit", type=int, default=0, help="stop after N products")
    ap.add_argument("--ids", default="", help="comma-separated product ids only")
    ap.add_argument("--csv", default=None, help="preview file for dry runs "
                    "(default: meta_descriptions_preview.csv, or meta_descriptions_preview_shop.csv with --shop)")
    args = ap.parse_args()
    target = "shop" if args.shop else "website"
    configure(target)
    if not args.csv:
        args.csv = "meta_descriptions_preview_shop.csv" if target == "shop" else "meta_descriptions_preview.csv"

    session = requests.Session()
    session.headers["User-Agent"] = UA
    wc_auth = HTTPBasicAuth(CK, CS)
    wp_auth = HTTPBasicAuth(WP_USER, WP_PASS) if WP_USER and WP_PASS else None

    print(f"[*] Store: {target} -> {STORE_URL}  |  mode: {'APPLY' if args.apply else 'DRY RUN'}")
    print("[*] Loading categories and collections...")
    cat_paths = load_category_paths(session, wc_auth)
    terms = load_collections(session)
    print(f"    {len(cat_paths)} categories, {len(terms)} collection terms")

    params = {"status": "publish", "_fields": "id,name,permalink,price,categories,brands,attributes,meta_data"}
    build = build_description_shop if target == "shop" else build_description
    if args.ids:
        params["include"] = args.ids

    writer = None
    if not args.apply:
        fh = open(args.csv, "w", newline="", encoding="utf-8")
        writer = csv.writer(fh)
        writer.writerow(["id", "name", "length", "meta_description", "permalink"])

    page, seen, changed, failed = 1, 0, 0, 0
    lengths, texts = [], {}
    while True:
        products, pages = get_json(session, f"{WC_API}/products", {**params, "per_page": PER_PAGE, "page": page}, wc_auth)
        if not products:
            break
        if args.limit:
            products = products[: args.limit - seen]
        collections = product_collections(session, [p["id"] for p in products], terms, wp_auth)

        updates = []
        for p in products:
            desc = build(p, cat_paths, collections.get(p["id"]))
            lengths.append(len(desc))
            texts.setdefault(desc, []).append(p["id"])
            current = next((m.get("value") for m in p.get("meta_data", []) if m.get("key") == META_KEY), None)
            if current != desc:
                updates.append({"id": p["id"], "meta_data": [{"key": META_KEY, "value": desc}]})
            if writer:
                writer.writerow([p["id"], clean(p.get("name")), len(desc), desc, p.get("permalink", "")])

        seen += len(products)
        changed += len(updates)
        if args.apply and updates:
            errors = batch_update(session, updates, wc_auth)
            failed += len(errors)
            for e in errors[:3]:
                print(f"    [!] product {e.get('id')}: {e['error'].get('message')}")
        verb = "written" if args.apply else "would change"
        print(f"  Page {page}/{pages}: {len(products)} products, {len(updates)} {verb}")

        if (args.limit and seen >= args.limit) or page >= pages:
            break
        page += 1
        time.sleep(0.15)  # polite pause for server CPU & Cloudflare

    dupes = sum(len(v) for v in texts.values() if len(v) > 1)
    print(f"\n[✔] {seen} products, {changed} {'updated' if args.apply else 'to update'}, {failed} failed.")
    if lengths:
        print(f"    length min/avg/max: {min(lengths)}/{sum(lengths) // len(lengths)}/{max(lengths)};"
              f" {dupes} products share their text with another product (usually same-name products).")
    if writer:
        fh.close()
        print(f"    Preview written to {args.csv}. Run with --apply to write.")
    else:
        print("    Clear the Cache Enabler cache so pages show the new tags.")


if __name__ == "__main__":
    main()

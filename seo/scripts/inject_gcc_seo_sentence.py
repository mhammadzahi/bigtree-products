"""
Write the regional availability sentence (meta `_bigtree_gcc_availability_notice`,
shown by the [bigtree_gcc_availability] shortcode) into every published product.

Usage:
    python3 inject_gcc_seo_sentence.py            # bigtree-group.com      (WC_* keys in .env)
    python3 inject_gcc_seo_sentence.py --website  # same as above
    python3 inject_gcc_seo_sentence.py --shop     # shop.bigtree-group.com (SHOP_WC_* keys in .env)
"""
import argparse
import os
import re
import sys
import time
import random
import requests
from requests.auth import HTTPBasicAuth

# ==============================================================================
# 1. LOAD .ENV CONFIGURATION
# ==============================================================================
def load_env(env_path=".env"):
    config = {}
    if not os.path.exists(env_path):
        print(f"[-] Error: {env_path} not found.")
        sys.exit(1)
    with open(env_path, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith("#"):
                continue
            if "=" in line:
                key, val = line.split("=", 1)
                config[key.strip()] = val.strip().strip("'\"")
    return config

env = load_env(".env")

_ap = argparse.ArgumentParser(description="Write the regional SEO sentence into every published product.")
_store = _ap.add_mutually_exclusive_group()
_store.add_argument("--website", action="store_true", help="run on bigtree-group.com (default)")
_store.add_argument("--shop", action="store_true", help="run on shop.bigtree-group.com (SHOP_WC_* keys)")
ARGS = _ap.parse_args()

if ARGS.shop:
    TARGET, PREFIX = "shop", "SHOP_WC_"
    STORE_URL = env.get("SHOP_WC_STORE_URL")
else:
    TARGET, PREFIX = "website", "WC_"
    STORE_URL = env.get("WC_STORE_URL") or env.get("WP_SITE_URL")
CK = env.get(f"{PREFIX}CONSUMER_KEY")
CS = env.get(f"{PREFIX}CONSUMER_SECRET")

if not STORE_URL or not CK or not CS:
    print(f"[-] Missing {PREFIX}STORE_URL, {PREFIX}CONSUMER_KEY, or {PREFIX}CONSUMER_SECRET in .env")
    sys.exit(1)

STORE_URL = STORE_URL.rstrip("/")
API_BASE = f"{STORE_URL}/wp-json/wc/v3"

# ==============================================================================
# 2. HIGH-VARIETY GCC SEO SENTENCE GENERATOR
# ==============================================================================
# Each city group is paired with the countries those cities are in, so a
# sentence never names Baghdad next to "South Africa and Kenya". Every group
# mixes a GCC hub with one or more of the expanded markets (Egypt, Jordan,
# Iraq, East and Southern Africa).
#
# Wherever the UAE is named it lists all seven emirates (UAE below), and
# wherever Saudi Arabia is named it lists its four main cities (KSA below).
# Those entries leave UAE and Saudi cities out of the city group, so no city
# is named twice.
#
# Every entry names at least one city outside the GCC, so no new sentence can
# equal an old GCC-only one: the `existing_notice != sentence` check in main()
# re-writes every product on the next run.
UAE = "the UAE (Abu Dhabi, Dubai, Sharjah, Ajman, Umm Al Quwain, Ras Al Khaimah, and Fujairah)"
KSA = "Saudi Arabia (Riyadh, Jeddah, Dammam, and Al Khobar)"

CITY_PAIRS = [
    "Cairo and Alexandria",
    "Alexandria and Cairo",
    "Amman and Cairo",
    "Baghdad and Erbil",
    "Kuwait City, Baghdad, and Erbil",
    "Amman and Baghdad",
    "Doha, Amman, and Cairo",
    "Johannesburg and Nairobi",
    "Muscat, Nairobi, and Dar es Salaam",
    "Abu Dhabi, Dar es Salaam, and Johannesburg",
    "Dubai, Cairo, Amman, and Baghdad",
    "Riyadh, Cairo, Nairobi, and Johannesburg",
    "Doha, Manama, and Alexandria",
    "Cairo and Nairobi",
    "Erbil, Baghdad, and Amman",
    "Abu Dhabi, Riyadh, Cairo, and Johannesburg",
]

# Index-aligned with CITY_PAIRS: COUNTRY_SETS[i] covers the cities in CITY_PAIRS[i].
COUNTRY_SETS = [
    f"{UAE}, {KSA}, and Egypt",
    f"{KSA} and Egypt",
    f"{UAE}, Jordan, and Egypt",
    f"{UAE} and Iraq (including the Kurdistan Region)",
    "Kuwait, Iraq, and the wider GCC",
    f"{KSA}, Jordan, and Iraq",
    "Qatar, Jordan, and Egypt",
    f"{UAE}, South Africa, and Kenya",
    "Oman, Kenya, and Tanzania",
    "the GCC, East Africa, and South Africa",
    "the GCC, Egypt, Jordan, and Iraq",
    "the Middle East and Africa",
    "Qatar, Bahrain, and Egypt",
    f"{KSA}, Egypt, and Kenya",
    f"{UAE}, Iraq, and Jordan",
    "the GCC, Egypt, and South Africa",
]

assert len(CITY_PAIRS) == len(COUNTRY_SETS), "CITY_PAIRS and COUNTRY_SETS must stay index-aligned"
MARKETS = list(zip(CITY_PAIRS, COUNTRY_SETS))

TEMPLATES = [
    "Available for trade specification, fast dispatch, and direct project delivery across {countries}, including major hubs like {cities}.",
    "In stock and specified for luxury residential and commercial developments in {cities}, with full logistics coverage across {countries}.",
    "Supplied directly to interior designers, architects, and contractors throughout {countries}, serving projects in {cities}.",
    "Approved for architectural specification and turnkey project delivery across {countries}, including {cities}.",
    "Available for regional procurement and site delivery to {cities}, with supply across {countries}.",
    "Specified for high-end hospitality and commercial interiors throughout {countries}, including {cities}.",
    "Direct regional supply across {countries}, with dedicated freight and customs clearance to {cities}.",
    "Ready for commercial specification across {countries}, with active project distribution in {cities}.",
    "Chosen for hotel, residential, and fit-out projects in {cities}, with coordinated project supply throughout {countries}.",
    "Sourced for hospitality, residential, and workplace interiors in {cities}, with shipping to project sites across {countries}.",
    "Our project team handles quotations, specification support, and delivery scheduling for clients throughout {countries}, including {cities}.",
    "Supplied to hospitality and residential projects in {cities}, with trade enquiries welcome from across {countries}.",
]

def generate_seo_sentence(product_id, product_name):
    """Generates a stable, unique, and SEO-rich sentence for a given product."""
    # Seed by product_id so repeating the script is deterministic; each choice
    # is uniform, so the 12 templates x 16 markets spread evenly over products.
    rand = random.Random(product_id)
    template = rand.choice(TEMPLATES)
    cities, countries = rand.choice(MARKETS)

    return template.format(cities=cities, countries=countries)

# ==============================================================================
# 3. BATCH INJECTION ENGINE
# ==============================================================================
def fetch_paged_products(session, page, per_page=100):
    url = f"{API_BASE}/products"
    params = {
        "per_page": per_page,
        "page": page,
        "status": "publish",
        "_fields": "id,name,meta_data"
    }
    res = session.get(url, params=params, timeout=30)
    if res.status_code == 400: # Page beyond total
        return [], 0
    res.raise_for_status()
    total_pages = int(res.headers.get("X-WP-TotalPages", 1))
    return res.json(), total_pages

def batch_update_products(session, updates):
    url = f"{API_BASE}/products/batch"
    payload = {"update": updates}
    res = session.post(url, json=payload, timeout=60)
    res.raise_for_status()
    return res.json()

def main():
    print(f"[*] Connecting to WooCommerce Store ({TARGET}): {STORE_URL}")
    session = requests.Session()
    session.auth = HTTPBasicAuth(CK, CS)

    # Test connection
    try:
        ping = session.get(f"{API_BASE}/system_status", timeout=15)
        if ping.status_code != 200:
            print(f"[!] Warning: System status returned HTTP {ping.status_code}. Checking products...")
    except Exception as e:
        print(f"[!] Connection test failed: {e}")

    page = 1
    total_processed = 0
    failures = 0
    META_KEY = "_bigtree_gcc_availability_notice"

    print("\n[*] Starting Batch Injection for GCC Market SEO Notices...")

    while True:
        try:
            products, total_pages = fetch_paged_products(session, page, per_page=100)
            if not products:
                break

            updates = []
            for p in products:
                pid = p["id"]
                pname = p.get("name", "Product")
                
                # Check if notice already exists to avoid redundant DB writes
                existing_notice = None
                for m in p.get("meta_data", []):
                    if m.get("key") == META_KEY:
                        existing_notice = m.get("value")
                        break
                
                # Generate sentence
                sentence = generate_seo_sentence(pid, pname)

                # Queue update if not matching
                if existing_notice != sentence:
                    updates.append({
                        "id": pid,
                        "meta_data": [
                            {"key": META_KEY, "value": sentence}
                        ]
                    })

            if updates:
                batch_update_products(session, updates)
                print(f"  [✓] Page {page}/{total_pages}: Injected SEO notice for {len(updates)} products.")
            else:
                print(f"  [-] Page {page}/{total_pages}: All {len(products)} products already up to date.")

            total_processed += len(products)

            if page >= total_pages:
                break

            page += 1
            failures = 0
            time.sleep(0.15) # Polite pause for server CPU & Cloudflare

        except KeyboardInterrupt:
            print("\n[!] Paused by user.")
            break
        except Exception as e:
            failures += 1
            if failures >= 5:
                print(f"[!] Error on page {page}: {e}. Giving up after 5 attempts.")
                break
            print(f"[!] Error on page {page}: {e}. Retrying in 5 seconds ({failures}/5)...")
            time.sleep(5)

    print(f"\n[✔] Finished! Processed {total_processed} total products.")
    print(f"[✔] Meta Key used: '{META_KEY}'")
    print("[*] Display via shortcode in Elementor: [bigtree_gcc_availability]")

if __name__ == "__main__":
    main()

"""
Set product image alt text to "<product name> | <category>" on a WooCommerce store.

Usage:
    python generate_alts.py --website   # bigtree-group.com      (WC_* keys in .env)
    python generate_alts.py --shop      # shop.bigtree-group.com (SHOP_WC_* keys in .env)
"""
import argparse
import requests
import sys
import time, os, html

from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry


# --- Configuration ---
# .env key prefix per target store.
TARGETS = {
    "website": "WC_",
    "shop": "SHOP_WC_",
}


def load_env(env_path=".env"):
    """Read KEY=VALUE lines from .env; real environment variables win."""
    config = {}
    if os.path.exists(env_path):
        with open(env_path, "r", encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                key, val = line.split("=", 1)
                config[key.strip()] = val.strip().strip("'\"")
    config.update({k: v for k, v in os.environ.items() if k in config or k.endswith(("STORE_URL", "CONSUMER_KEY", "CONSUMER_SECRET"))})
    return config


def parse_args():
    parser = argparse.ArgumentParser(description="Bulk-set product image alt text on a WooCommerce store.")
    group = parser.add_mutually_exclusive_group(required=True)
    group.add_argument("--website", action="store_true", help="run on bigtree-group.com (WC_* keys)")
    group.add_argument("--shop", action="store_true", help="run on shop.bigtree-group.com (SHOP_WC_* keys)")
    return parser.parse_args()


args = parse_args()
TARGET = "shop" if args.shop else "website"
PREFIX = TARGETS[TARGET]
env = load_env()

SITE_URL = (env.get(f"{PREFIX}STORE_URL") or "").rstrip("/")
CONSUMER_KEY = env.get(f"{PREFIX}CONSUMER_KEY")
CONSUMER_SECRET = env.get(f"{PREFIX}CONSUMER_SECRET")

if not SITE_URL or not CONSUMER_KEY or not CONSUMER_SECRET:
    sys.exit(f"[-] Missing {PREFIX}STORE_URL, {PREFIX}CONSUMER_KEY or {PREFIX}CONSUMER_SECRET in .env")

print(f"[*] Target: {TARGET} -> {SITE_URL}")


def create_resilient_session():
    """Configure a requests session with automatic retries and browser headers."""
    session = requests.Session()
    
    # Mask as a standard browser and disable Keep-Alive to prevent EOF drops
    session.headers.update({
        "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36",
        "Connection": "close"
    })
    
    # Configure exponential backoff for 500-level errors and connection drops
    retries = Retry(
        total=5,
        backoff_factor=2, # Wait 2s, 4s, 8s between retries
        status_forcelist=[429, 500, 502, 503, 504],
        allowed_methods=["HEAD", "GET", "PUT", "OPTIONS"]
    )
    
    adapter = HTTPAdapter(max_retries=retries)
    session.mount("https://", adapter)
    session.mount("http://", adapter)
    
    return session

def generate_image_alts():
    session = create_resilient_session()
    page = 1
    per_page = 50
    failures = 0

    print("Starting Resilient Bulk Alt-Text Generation...")
    
    while True:
        print(f"\n--- Fetching Page {page} ---")
        endpoint = f"{SITE_URL}/wp-json/wc/v3/products"
        
        params = {
            "per_page": per_page, 
            "page": page, 
            "_fields": "id,name,categories,images"
        }
        
        try:
            response = session.get(
                endpoint, 
                auth=(CONSUMER_KEY, CONSUMER_SECRET), 
                params=params,
                timeout=30
            )
            
            if response.status_code in (401, 403):
                sys.exit(f"[ERROR] {response.status_code} from {SITE_URL}: check the {PREFIX}* API keys in .env")
            if response.status_code != 200:
                failures += 1
                print(f"[ERROR] Failed to fetch page {page}. Status: {response.status_code} (attempt {failures}/5)")
                if failures >= 5:
                    print(f"[ERROR] Giving up on page {page}, moving on.")
                    page += 1
                    failures = 0
                # Wait before trying again in case of severe rate limiting
                time.sleep(5)
                continue
            failures = 0

            products = response.json()
            
            if not products:
                print("\n[COMPLETE] Finished processing all products.")
                break
                
            for product in products:
                product_id = product.get('id')
                name = html.unescape(product.get('name', 'Product'))
                categories = product.get('categories', [])
                images = product.get('images', [])

                if not images:
                    continue

                primary_category = html.unescape(categories[0]['name']) if categories else "Uncategorized"
                target_alt_text = f"{name} | {primary_category}"
                
                updated_images = []
                needs_update = False
                
                for img in images:
                    current_alt = img.get('alt', '')
                    if current_alt != target_alt_text:
                        needs_update = True
                        
                    updated_images.append({
                        "id": img['id'],
                        "alt": target_alt_text
                    })
                
                if needs_update:
                    update_endpoint = f"{SITE_URL}/wp-json/wc/v3/products/{product_id}"
                    update_payload = {"images": updated_images}
                    
                    try:
                        update_req = session.put(
                            update_endpoint, 
                            auth=(CONSUMER_KEY, CONSUMER_SECRET), 
                            json=update_payload,
                            timeout=30
                        )
                        
                        if update_req.status_code in [200, 201]:
                            print(f"[SUCCESS] ID {product_id} | Alt updated to: '{target_alt_text}'")
                        else:
                            print(f"[ERROR] ID {product_id} | Update failed. Status: {update_req.status_code} | {update_req.text}")
                    
                    except requests.exceptions.RequestException as pe:
                        print(f"[WARNING] ID {product_id} | Skipped due to connection error: {str(pe)}")
                        # Continue to the next product despite this failure
                        continue
                        
                else:
                    print(f"[SKIP] ID {product_id} | Alt text already matches: '{target_alt_text}'")
                    
            page += 1
            time.sleep(1) 

        except requests.exceptions.RequestException as e:
            print(f"[ERROR] Page {page} failed due to network issue: {str(e)}")
            # Increment page to prevent infinite loops on a permanently dead page
            page += 1
            time.sleep(5)

if __name__ == "__main__":
    generate_image_alts()

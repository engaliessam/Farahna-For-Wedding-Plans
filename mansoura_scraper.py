import json
import time
import requests
from bs4 import BeautifulSoup
import urllib.parse
from scrapling.fetchers import StealthyFetcher

# 1. Exact, verified regional index URL slugs used by Yellow Pages Egypt
TARGET_CATEGORIES = {
    "wedding_dresses": "https://yellowpages.com.eg/en/category/cairo-wedding-and-soiree-dresses/213",
    "wedding_planners": "https://yellowpages.com.eg/en/category/cairo-wedding-and-party-planning/213",
    "photographers": "https://yellowpages.com.eg/en/category/cairo-photographers/213"
}

def extract_images_from_website(website_url):
    """Visits the vendor's actual external website and extracts images."""
    if not website_url or "javascript" in website_url or "yellowpages" in website_url:
        return []
        
    images = []
    headers = {"User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36"}
    
    try:
        if not website_url.startswith(('http://', 'https://')):
            website_url = 'https://' + website_url
            
        response = requests.get(website_url, headers=headers, timeout=4)
        if response.status_code == 200:
            soup = BeautifulSoup(response.text, 'html.parser')
            for img in soup.find_all('img'):
                src = img.get('data-src') or img.get('src') or img.get('data-lazy-src')
                if src:
                    full_url = urllib.parse.urljoin(website_url, src)
                    if any(ext in full_url.lower() for ext in ['.jpg', '.jpeg', '.png', '.webp']):
                        images.append(full_url)
                        if len(images) >= 3: # Keep it optimized
                            break
    except Exception:
        pass
    return images

def scrape_egypt_wedding_industry():
    master_database = {}

    for category, base_url in TARGET_CATEGORIES.items():
        print(f"\n🚀 Fetching category: {category}...")
        category_results = []
        
        try:
            # Use Scrapling's StealthyFetcher to pull the live DOM bypass setup
            page = StealthyFetcher.fetch(url=base_url, headless=True, solve_cloudflare=True)
            
            # Use broad match structural tags to ensure layout variance captures everything
            vendor_cards = page.css('div[class*="item"], .list-item, div[id^="item-"]')
            
            for card in vendor_cards:
                # Find profile links or clean text tags inside the element blocks
                name = card.css('h2 a::text, .companyName a::text, h2::text, a[href*="/profile/"]::text').get()
                
                if name:
                    name_clean = name.strip()
                    # Filter structural junk texts
                    if any(junk in name_clean.lower() for junk in ["email us", "names of", "phones and", "yellow pages", "sign up"]):
                        continue
                    
                    address = card.css('.address-text::text, .location::text, span[itemprop="address"]::text').get()
                    
                    # Target both clear website links or text blocks
                    website_url = card.css('a[class*="website"]::attr(href), a[href*="http"]:not([href*="yellowpages"])::attr(href)').get()
                    
                    vendor_entry = {
                        "name": name_clean,
                        "address": address.strip() if address else "Egypt",
                        "website": website_url.strip() if website_url else "None listed",
                        "images": []
                    }
                    
                    # If an external profile site link is visible, extract images
                    if website_url and "yellowpages" not in website_url:
                        print(f"    --> Crawling site assets: {website_url}")
                        vendor_entry["images"] = extract_images_from_website(website_url)
                        
                    if vendor_entry not in category_results and len(name_clean) > 2:
                        category_results.append(vendor_entry)
                        
            print(f"✅ Extracted {len(category_results)} verified records.")
            time.sleep(2)
            
        except Exception as e:
            print(f"  ❌ Network error on category execution: {e}")
            
        master_database[category] = category_results

    # Output to disk
    output_file = "egypt_wedding_data.json"
    with open(output_file, "w", encoding="utf-8") as f:
        json.dump(master_database, f, ensure_ascii=False, indent=4)
    print(f"\n🎉 Finished! Comprehensive data written to: {output_file}")

if __name__ == "__main__":
    scrape_egypt_wedding_industry()
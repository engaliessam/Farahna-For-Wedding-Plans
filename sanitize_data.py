import json

# Load your raw scraped JSON payload
raw_data = """
{
    "wedding_dresses": [
        {"name": "4M Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "A & L  Atelier", "address": "", "website": "http://aymanlahmouni.com/", "images": []},
        {"name": "A & L  Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "A 2 M Wedding Dress", "address": "", "website": "None listed", "images": []},
        {"name": "Abeer Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Abou Ashour Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Abou El Nasr Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Abou Mariam Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Abou Raya Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Aboud Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Aboudy Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Acacia For Dresses", "address": "", "website": "None listed", "images": []},
        {"name": "Adam Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Afrah Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Ahla Laila Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Atelier", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Fathy Atelier", "address": "", "website": "None listed", "images": []}
    ],
    "wedding_planners": [
        {"name": "RG Event Planning Services - Rasha Ghoubashi", "address": "", "website": "https://www.rgevent-eg.com/", "images": ["https://rgevent-eg.com/wp-content/uploads/2025/07/logo.png", "https://rgevent-eg.com/wp-content/uploads/2025/07/logo.png", "https://rgevent-eg.com/wp-content/uploads/2025/07/icon.png"]},
        {"name": "RG Event Planning Services - Rasha Ghoubashi", "address": "", "website": "None listed", "images": []},
        {"name": "At RG Event, our story revolves around passion, precision, and excellence. The company was founded by CEO Rasha Ghoubashi, who has over 14 years of experience in the event management industry, making RG Event a trusted name in delivering unforgettable experiences.", "address": "Egypt", "website": "None listed", "images": []},
        {"name": "4 Kids", "address": "", "website": "None listed", "images": []},
        {"name": "4 Lovers", "address": "", "website": "None listed", "images": []},
        {"name": "A & N", "address": "", "website": "None listed", "images": []},
        {"name": "A To Z For Events Organizing & Wedding Planning", "address": "", "website": "None listed", "images": []},
        {"name": "Aaloushy DJ", "address": "", "website": "None listed", "images": []},
        {"name": "Afrah Baladna", "address": "", "website": "None listed", "images": []},
        {"name": "Africano DJ", "address": "", "website": "None listed", "images": []},
        {"name": "Ahfad El Habashy", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed El Baramlgy Events", "address": "", "website": "http://ahmedelbramlgyevents.com/", "images": []},
        {"name": "Ahmed El Baramlgy Events", "address": "", "website": "None listed", "images": []},
        {"name": "Al Afandy", "address": "", "website": "None listed", "images": []},
        {"name": "Al Goudy", "address": "", "website": "None listed", "images": []},
        {"name": "Al Shehab Modern Tents", "address": "", "website": "None listed", "images": []},
        {"name": "Alaa El Din", "address": "", "website": "None listed", "images": []},
        {"name": "Alwaneta", "address": "", "website": "None listed", "images": []},
        {"name": "Aly Ashour Tents", "address": "", "website": "None listed", "images": []},
        {"name": "Amazon DG", "address": "", "website": "None listed", "images": []},
        {"name": "Amer", "address": "", "website": "None listed", "images": []}
    ],
    "photographers": [
        {"name": "360 Solutions", "address": "", "website": "https://www.360marketingsolution.com/", "images": ["https://static.wixstatic.com/media/9c6790_ebc250935c04458cacc53f690415b027~mv2.png/v1/fill/w_280,h_97,al_c,q_85,usm_0.66_1.00_0.01,enc_avif,quality_auto/2022-New-360-Solutions-Logo-Final-Blue-045184.png", "https://static.wixstatic.com/media/11062b_943b58c87b634b808d4e21c87d169803~mv2.jpg/v1/fill/w_186,h_95,al_c,q_80,usm_0.66_1.00_0.01,blur_3,enc_avif,quality_auto/11062b_943b58c87b634b808d4e21c87d169803~mv2.jpg", "https://static.wixstatic.com/media/9c6790_60b72affe55048b7925fffcfa8d37d28f000.jpg/v1/fill/w_186,h_191,al_c,q_80,usm_0.66_1.00_0.01,blur_3,enc_avif,quality_auto/9c6790_60b72affe55048b7925fffcfa8d37d28f000.jpg"]},
        {"name": "360 Solutions", "address": "", "website": "None listed", "images": []},
        {"name": "ABC - Amateur Photography Club", "address": "", "website": "None listed", "images": []},
        {"name": "Abu Samra Photography", "address": "", "website": "http://www.abusamra-photography.com/", "images": ["https://images.squarespace-cdn.com/content/v1/59a84bf059cc689604329b72/1595881903365-SJ4VOSRCLKXH1C9RPE1G/6.jpg", "https://images.squarespace-cdn.com/content/v1/59a84bf059cc689604329b72/1595882717996-MBY9X728AXCD2MHL96SX/2.jpg", "https://images.squarespace-cdn.com/content/v1/59a84bf059cc689604329b72/1595883660847-W5XHMZ1T4AMXLXPL8GN8/4.jpg"]},
        {"name": "Abu Samra Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Mokhtar Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Nagaty Photography", "address": "", "website": "http://www.ahmednagaty.com/", "images": []},
        {"name": "Ahmed Nagaty Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Osama Photograph", "address": "", "website": "None listed", "images": []},
        {"name": "Ahmed Rajeep Media & Production", "address": "", "website": "None listed", "images": []},
        {"name": "Air Shater", "address": "", "website": "None listed", "images": []},
        {"name": "Alaa For Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Alberto Commercial Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Alfredo Photographer", "address": "", "website": "https://sites.google.com/view/alfredo-photographer", "images": []},
        {"name": "Alfredo Photographer", "address": "", "website": "None listed", "images": []},
        {"name": "Amgad Edward", "address": "", "website": "http://www.amgadedward.com/", "images": ["https://amgadedward.com/wp-content/uploads/2021/10/cropped-cropped-Logo-Amgad-Edward-Web.png", "https://amgadedward.com/wp-content/uploads/2021/10/cropped-panner-web.jpg", "https://amgadedward.com/wp-content/uploads/2026/04/668580382_26487218810917603_2723434352940477453_n-853x1080.jpg"]},
        {"name": "Amgad Edward", "address": "", "website": "None listed", "images": []},
        {"name": "Amir William Photography", "address": "", "website": "http://www.amirwilliam.com/", "images": []},
        {"name": "Amir William Photography", "address": "", "website": "None listed", "images": []},
        {"name": "Beauty Colour", "address": "", "website": "None listed", "images": []},
        {"name": "Cairo Photography Club", "address": "", "website": "http://www.cairophotography.club/", "images": []},
        {"name": "Cairo Photography Club", "address": "", "website": "None listed", "images": []},
        {"name": "Camera Game", "address": "", "website": "None listed", "images": []},
        {"name": "Camertak", "address": "", "website": "http://www.camertak.com/", "images": []},
        {"name": "Camertak", "address": "", "website": "None listed", "images": []},
        {"name": "Cooty Images", "address": "", "website": "http://www.cootyimages.com/", "images": []},
        {"name": "Cooty Images", "address": "", "website": "None listed", "images": []},
        {"name": "Dodge Works", "address": "", "website": "None listed", "images": []},
        {"name": "Egypt 2000 Co.", "address": "", "website": "None listed", "images": []}
    ]
}
"""

data = json.loads(raw_data)
cleaned_database = {}

for category, vendors in data.items():
    unique_vendors = {}
    
    for item in vendors:
        name = item["name"].strip()
        
        # 1. Filter out long layout paragraph bugs picked up by the selector
        if len(name) > 60:
            continue
            
        # 2. Set an absolute fallback address if it's missing
        address = item["address"].strip() if item["address"] else "Egypt"
        
        # 3. Strip duplicate trailing values inside image arrays
        images = list(set(item["images"]))
        
        website = item["website"].strip()
        
        # 4. Smart De-duplication Logic:
        # If the business already exists in our dictionary, only update it if 
        # the current record contains a valid URL or actual scraped images.
        if name in unique_vendors:
            if website != "None listed" and unique_vendors[name]["website"] == "None listed":
                unique_vendors[name]["website"] = website
            if images and not unique_vendors[name]["images"]:
                unique_vendors[name]["images"] = images
        else:
            unique_vendors[name] = {
                "name": name,
                "address": address,
                "website": website,
                "images": images
            }
            
    cleaned_database[category] = list(unique_vendors.values())

# Write out clean structured production database file
with open("cleaned_egypt_wedding_data.json", "w", encoding="utf-8") as f:
    json.dump(cleaned_database, f, ensure_ascii=False, indent=4)

print("✨ JSON data cleaned, de-duplicated, and structured successfully!")
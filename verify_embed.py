#!/usr/bin/env python3
"""
Verify embedded Vidyard media on node/4
"""
import os
import time
from selenium import webdriver
from selenium.webdriver.common.by import By
from selenium.webdriver.chrome.options import Options

BASE_URL = "http://127.0.0.1:8080"
NODE_URL = f"{BASE_URL}/node/4"
SCREENSHOT_DIR = "/workspace/screenshots_verification"

os.makedirs(SCREENSHOT_DIR, exist_ok=True)

def setup_driver():
    chrome_options = Options()
    chrome_options.add_argument('--headless')
    chrome_options.add_argument('--no-sandbox')
    chrome_options.add_argument('--disable-dev-shm-usage')
    chrome_options.add_argument('--disable-gpu')
    chrome_options.add_argument('--window-size=1280,1024')
    driver = webdriver.Chrome(options=chrome_options)
    driver.implicitly_wait(5)
    return driver

def take_screenshot(driver, name):
    path = os.path.join(SCREENSHOT_DIR, f"{name}.png")
    driver.save_screenshot(path)
    print(f"✓ Screenshot: {name}.png")
    return path

def main():
    driver = setup_driver()
    
    try:
        print("\n" + "="*70)
        print("VIDYARD EMBED VERIFICATION - Node /node/4")
        print("="*70)
        
        print("\n=== STEP 4: VERIFY AS ADMIN ===")
        # Login first
        driver.get(f"{BASE_URL}/user/login")
        time.sleep(1)
        driver.find_element(By.ID, "edit-name").send_keys("admin")
        driver.find_element(By.ID, "edit-pass").send_keys("admin")
        driver.find_element(By.ID, "edit-submit").click()
        time.sleep(2)
        print("✓ Logged in as admin")
        
        # Visit node
        driver.get(NODE_URL)
        time.sleep(4)  # Wait for Vidyard v4.js to load
        take_screenshot(driver, "01_node_admin_view")
        
        page_source = driver.page_source
        
        admin_checks = {
            "page_title": ("Page title contains 'Demo Vidyard embed'", "Demo Vidyard embed" in driver.title),
            "vidyard_player": ("vidyard-player-embed element", "vidyard-player-embed" in page_source),
            "data_uuid": ("data-uuid JvvRU6eiRYmDDHUm8zVimc", "JvvRU6eiRYmDDHUm8zVimc" in page_source),
            "data_v4": ("data-v=\"4\"", 'data-v="4"' in page_source),
            "v4js_script": ("v4.js script loaded", "play.vidyard.com/embed/v4.js" in page_source),
            "drupal_media": ("drupal-media element", "drupal-media" in page_source),
        }
        
        print("\nAdmin view checks:")
        for key, (desc, result) in admin_checks.items():
            status = "✓" if result else "✗"
            print(f"  {status} {desc}")
        
        admin_pass = admin_checks["vidyard_player"][1] and admin_checks["data_uuid"][1] and admin_checks["v4js_script"][1]
        
        # Save page source
        with open(os.path.join(SCREENSHOT_DIR, "02_admin_source.html"), "w") as f:
            f.write(page_source)
        print("✓ Saved admin page source")
        
        print(f"\n{'✓ PASS' if admin_pass else '✗ FAIL'}: Admin view (core checks)")
        
        print("\n=== STEP 5: VERIFY AS ANONYMOUS ===")
        # Logout
        driver.get(f"{BASE_URL}/user/logout")
        time.sleep(2)
        print("✓ Logged out")
        
        # Visit node as anonymous
        driver.get(NODE_URL)
        time.sleep(4)
        take_screenshot(driver, "03_node_anon_view")
        
        anon_source = driver.page_source
        has_login_form = "user-login-form" in anon_source
        
        anon_checks = {
            "no_login": ("No login form (anonymous can view)", not has_login_form),
            "page_title": ("Page title contains 'Demo Vidyard embed'", "Demo Vidyard embed" in driver.title),
            "vidyard_player": ("vidyard-player-embed element", "vidyard-player-embed" in anon_source),
            "data_uuid": ("data-uuid JvvRU6eiRYmDDHUm8zVimc", "JvvRU6eiRYmDDHUm8zVimc" in anon_source),
            "data_v4": ("data-v=\"4\"", 'data-v="4"' in anon_source),
            "v4js_script": ("v4.js script loaded", "play.vidyard.com/embed/v4.js" in anon_source),
        }
        
        print("\nAnonymous view checks:")
        for key, (desc, result) in anon_checks.items():
            status = "✓" if result else "✗"
            print(f"  {status} {desc}")
        
        anon_pass = anon_checks["no_login"][1] and anon_checks["vidyard_player"][1] and anon_checks["v4js_script"][1]
        
        # Save anonymous source
        with open(os.path.join(SCREENSHOT_DIR, "04_anon_source.html"), "w") as f:
            f.write(anon_source)
        print("✓ Saved anonymous page source")
        
        print(f"\n{'✓ PASS' if anon_pass else '✗ FAIL'}: Anonymous view (core checks)")
        
        print("\n" + "="*70)
        print("FINAL RESULTS")
        print("="*70)
        print(f"Node URL: {NODE_URL}")
        print(f"Step 4 (Admin view): {'✓ PASS' if admin_pass else '✗ FAIL'}")
        print(f"Step 5 (Anonymous view): {'✓ PASS' if anon_pass else '✗ FAIL'}")
        print(f"\nScreenshots: {SCREENSHOT_DIR}")
        
        if admin_pass and anon_pass:
            print("\n✓✓✓ ALL CORE CHECKS PASSED ✓✓✓")
            print("The Vidyard v4 player is correctly embedded and accessible.")
        else:
            print("\n⚠ SOME CHECKS FAILED")
            print("Review screenshots and source files for details.")
        
        print("="*70)
        
    except Exception as e:
        print(f"\n✗ ERROR: {e}")
        import traceback
        traceback.print_exc()
        take_screenshot(driver, "error")
    finally:
        driver.quit()

if __name__ == "__main__":
    main()

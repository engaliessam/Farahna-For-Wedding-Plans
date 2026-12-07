# Vendor sign-up and approval

## How a vendor joins
1. They create an account at `/login?mode=register&role=vendor` (the "For vendors" page links there).
2. Opening their dashboard sends them to `/join` until they are approved.
3. On `/join` they pick a category, enter the business name, Mansoura area, prices and
   the business mobile number. The number is confirmed with a 6-digit code (SMS or WhatsApp).
4. After sending, they add photos and can let the AI listing writer draft the Arabic description.
5. The application is `pending`. Admins get an in-app notification.

Businesses already listed from the Google Places import can still use `/claim` instead.

## How an admin reviews
Admin dashboard → **Vendor onboarding**. Pick an application to see the details, owner and photos.

- **Approve and publish** makes the listing public, approves its photos, picks a cover,
  and tells the vendor by email and in the app.
- **Send back with reason** marks it `rejected`. The vendor sees the reason on `/join`,
  fixes it and sends it again, which puts it back in the queue.

## Hiding the sample listings at launch
Every vendor that existed before sign-ups opened is flagged as a sample (`vendors.is_sample`).
Imported Google Places leads and real sign-ups are not.

- Set `HIDE_SAMPLE_VENDORS=true` in `.env.docker` and restart the app to hide samples from the
  public site. Nothing is deleted, so set it back to `false` to show them again.
- `php artisan vendors:samples` shows how many samples and real vendors there are.
  `php artisan vendors:samples --mark` flags hand-added vendors again (useful after loading seed SQL).
- Admin → **Vendors** has a "Mark sample / Mark real" button per vendor and a filter.

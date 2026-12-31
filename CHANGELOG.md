# Changelog

## 0.2.6

- Add upcoming bookings for buyers and hosts.

## 0.2.5

### Security
- A signed-out visitor can no longer see the title of a guest's listing through an old page address.

### Changed
- Buyers see Bookings in the main part of the account menu, not under Selling.
- The account menu loads faster.

### Fixed
- The bookings page finds a bookable listing also when the seller has many newer listings.

## 0.2.4

### Changed
- Tested with Shopclass 7.2.

## 0.2.3

### Changed
- Links and forms keep the visitor's language on Shopclass 7.3 and later.
- Bookings appears only for users with a booking or a listing in a bookable category.
- On Shopclass 7.2, Bookings appears under Selling with a calendar icon.
- The account menu checks bookable listings once per request.

## 0.2.2

### Changed
- Uses `getInstance()` in place of the deprecated `newInstance()`.

## 0.2.1

### Changed
- Docs: README rewritten in plain language.

## 0.2.0

### Changed
- Settings use short labels with one line of help each.
- The Bookings status tabs scroll on a phone, using core's tab strip.

## 0.1.0

### New
- Book a listing for nights (check-in and check-out) or a time slot, chosen per category.
- Calendar on the listing page, keyboard and screen-reader friendly, with no jQuery or library.
- Sellers turn bookings on per listing and set minimum nights, slot length, weekly hours, closed dates and auto-confirm.
- Sellers accept, decline or cancel from their account; buyers cancel from their account or the e-mail.
- Guests confirm their request from an e-mailed link that carries no personal details; guest requests are rate-limited.
- Signed-in and API requests are rate-limited per account, capped in how many may wait, and use the account's e-mail address.
- E-mails to buyer and seller go through the job queue.
- Unanswered requests expire after a set number of hours.
- No double bookings: overlap check under a row lock, and a unique key on each live booking's start.
- Private iCal feed per listing, with no buyer details.
- Sellers import other calendars (Airbnb, Booking.com, Google) by address; their busy dates are closed every hour.
- Bookings are in the member's data export, and are made anonymous when the account is deleted.
- Admin list of all bookings by status.
- REST API: read a listing's calendar, send a booking request.
- Uninstalling deletes all bookings and settings; deactivating keeps them.

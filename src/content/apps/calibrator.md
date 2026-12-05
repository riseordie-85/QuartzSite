---
name: Quartz Calibrator
tagline: The desktop core of the Quartz suite.
summary: Lines up your ebooks with their audiobooks for Read-Along, on your own computer.
status: beta
stone: core
core: true
order: 8
platforms: [windows, mac, linux]
repo: riseordie-85/QuartzCalibrator
download: desktop
features:
  - title: Read-Along maps
    text: Point it at an ebook and its audiobook. It listens once, works out when every sentence is said, and saves a small map to put beside the book. Quartz Reader then highlights each sentence as Quartz Lore reads it.
  - title: Fast on a graphics card, fine without one
    text: A graphics card does a whole book in minutes. A laptop, an older Mac or a Steam Deck gets there too, just slower. Either way it's once per book.
  - title: Hears what it hears, places what it doesn't
    text: Matches the narration to the book from its surest runs of words outwards, skips credits and pages the narrator leaves out, and places any word it misheard by forced alignment.
  - title: Made for your library
    text: Takes the audiobook's files in the same order Quartz Lore plays them, and counts the book's text exactly the way Quartz Reader does.
  - title: Sync, fonts and themes
    text: Moving reading data between the Quartz apps, installing fonts and themes, and setting up QuartzInk e-readers.
    planned: true
guide:
  title: How to make a Read-Along map
  steps:
    - title: Start with a matching pair
      text: The EPUB you read in Quartz Reader and the audiobook you play in Quartz Lore, of the same book and edition. An abridged audiobook, or a different edition of the ebook, won't line up.
    - title: Choose the ebook
      text: Drop the EPUB on the **Ebook** box, or click **Choose EPUB**. Its cover and title show up when it's read.
    - title: Choose the audiobook
      text: Drop its folder, or its one file, on the **Audiobook** box. Use the same files Quartz Lore plays, in M4B, M4A, MP3, AAC, OGG, Opus, FLAC, WAV, WMA or MKA.
    - title: Calibrate
      text: Click **Calibrate**. The first time, it fetches its speech model. An 11-hour book takes about 10 minutes on a graphics card, and longer on the processor. You can keep using your computer, or cancel at any time.
    - title: Check the result
      text: It shows how many sentences it timed and how much of the narration matched the book. A low match usually means the ebook and audiobook are different editions.
    - title: Put the map beside the book
      text: It's saved next to the EPUB as a `.readalong.json` named after it. Copy it to your phone, into the same folder as the EPUB in Quartz Reader's library folder.
    - title: Read along
      text: Open the book in Quartz Reader and tap the **Read-Along** button beside the timeline. Quartz Lore starts playing, Reader says it's following sentence by sentence, and each sentence lights up as it's read.
  notes:
    - Read-Along needs Quartz Reader and Quartz Lore both installed from this site, and the audiobook in Lore's library.
    - To jump the audiobook somewhere else, select a sentence while reading along and choose **Listen from here**.
    - Running the same book again, say with a corrected EPUB, takes seconds, since Calibrator remembers what it heard.
    - Copy-protected audiobooks, like Audible's AAX files, can't be read.
privacy:
  - Runs entirely on your computer. Your books and audiobooks are never uploaded.
  - The only downloads are its own parts, the first time it starts.
  - No ads, no analytics and no accounts.
---

The center stone of the Quartz suite: a desktop app that does the heavy lifting the phone apps shouldn't.

For now it makes Read-Along maps, lining up an ebook with its audiobook so Quartz Reader can follow Quartz Lore sentence by sentence. Over time it's where the Quartz apps meet: syncing, fonts, themes and more.

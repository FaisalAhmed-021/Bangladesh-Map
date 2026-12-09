# Data notes - read before you publish

## Sources
* **Boundary shapes**: geoBoundaries gbOpen Bangladesh ADM3 (simplified), licence **CC BY 4.0**, derived from Bangladesh Bureau of Statistics (BBS) / OCHA data, reference year 2020.
  Obtained through the open-source npm package `bangladesh-geojson` (MIT code, data under CC BY 4.0). Keep the attribution in the page footer.
  District and division shapes are **built by merging upazila shapes**, so they follow the same 2020 boundaries.
* **Official counts** (8 divisions, 64 districts, 495 upazilas, per-district upazila counts): your file `Bangladesh_Administrative_Map_Reference.txt`
  (Survey of Bangladesh NSDI / Open Admin Data). The map shows these official numbers in tooltips and panels.
* **Bangla names**: from the same package; city thanas have no Bangla name in the source.

## Known limits (be honest about these on your site if you can)
1. **The shapes are from 2020, the counts are current.** The boundary file draws **483 upazilas**; your official list has **495**.
   In 12 districts exactly one upazila is not drawn (Barguna, Patuakhali, Chattogram, Cumilla, Cox's Bazar, Khagrachhari, Madaripur,
   Mymensingh, Natore, Habiganj, Sunamganj, Sylhet), for example newer upazilas such as Eidgaon, Madhyanagar and Dasar.
   The district panel shows a notice whenever this happens. 52 of 64 districts match the official count exactly.
2. **City thanas**: 61 areas are metropolitan thanas of city corporations (41 in Dhaka, 11 in Chattogram, 5 in Khulna, 4 in Rajshahi).
   They are drawn and clickable but are **not counted as upazilas**, as in your reference file.
3. **District membership was repaired by script.** The source file leaves 118 areas unlabelled and mislabels a few duplicate names
   (for example Dhaka's Mirpur vs Kushtia's Mirpur). I re-assigned them by name plus location and hand-fixed the leftovers.
   The result is consistent with your official counts in 52 districts, but **spot-check** the districts you care about.
4. Shapes are simplified for fast loading; they are for display, not surveying. This is not a legally certified boundary map.
5. The starter places were written from general knowledge and are unverified. Review them in the admin panel.

## Upgrading the boundaries later
Replace `public/data/*.geojson` (keep the `slug`, `name`, `kind` properties) and `database/data/hierarchy.json`, then run
`php artisan db:seed --class=GeographySeeder`. The Survey of Bangladesh NSDI catalogue and HDX (`cod-ab-bgd`) are the best official sources; both were
unreachable from the workspace used to build this project, so download them yourself if you want a newer boundary set.

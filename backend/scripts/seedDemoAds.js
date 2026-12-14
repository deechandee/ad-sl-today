/**
 * Seeds 20 Ayurvedic-therapy demo ads (English + Sinhala descriptions) plus
 * the Ayurveda categories they use, for showing the site to clients.
 * Everything is owned by one dedicated "Demo Seller" account so it can be
 * removed in one command.
 *
 * Usage:
 *   node scripts/seedDemoAds.js            # (re)create the demo ads
 *   node scripts/seedDemoAds.js --remove   # delete demo ads, their images and the demo seller
 *
 * Images are expected at backend/uploads/ads/demo-<name>.jpg (uploads/ is
 * git-ignored, so they are not in the repo). Views/likes are left at 0 on
 * purpose — nothing here fakes engagement numbers. The Ayurveda categories
 * are left in place by --remove; delete them from the admin dashboard if unwanted.
 */
require('dotenv').config();
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const bcrypt = require('bcryptjs');
const mongoose = require('mongoose');
const Ad = require('../src/models/Ad');
const AdLevel = require('../src/models/AdLevel');
const Category = require('../src/models/Category');
const Notification = require('../src/models/Notification');
const Order = require('../src/models/Order');
const User = require('../src/models/User');
const { slugify } = require('../src/controllers/categoryController');

const DEMO_EMAIL = 'demo.seller@adsltoday.test';
// Not a real number, so nobody gets WhatsApp messages from demo listings.
const DEMO_WHATSAPP = '0770000000';
const ADS_DIR = path.join(__dirname, '..', 'uploads', 'ads');

const T = 'Ayurvedic Therapies';
const R = 'Wellness Retreats';
const D = 'Doctors & Consultations';
const H = 'Herbal Oils & Medicines';
const P = 'Herbal Tea & Wellness Products';
const Y = 'Yoga & Meditation';
const CATEGORY_NAMES = [T, R, D, H, P, Y];

const DEMO_ADS = [
  {
    title: 'Shirodhara Oil Therapy – Traditional Ayurvedic Relaxation Treatment',
    category: T,
    city: 'Kandy',
    level: 'Featured',
    images: ['shirodhara-1', 'shirodhara-2'],
    en: 'Experience Shirodhara, a calming traditional Ayurvedic therapy where warm herbal oil is gently poured over the forehead. Unwind from daily stress in a quiet, clean and private therapy room. Session length is about 45 minutes.\nPrice: Rs. 6,500 per session. Advance booking required.',
    si: 'උණුසුම් ඖෂධීය තෙල් නළලට සෙමින් වත් කරන, සන්සුන් බව ලබා දෙන සම්ප්‍රදායික ආයුර්වේද ප්‍රතිකාරයක් වන ශිරෝධාරාව අත්විඳින්න. නිහඬ, පිරිසිදු හා පෞද්ගලික ප්‍රතිකාර කාමරයක දෛනික ආතතියෙන් මිදී විවේකයක් ලබා ගන්න. ප්‍රතිකාර කාලය මිනිත්තු 45ක් පමණ වේ.\nමිල: සැසියකට රු. 6,500. කල්තියා වෙන්කර ගැනීම අවශ්‍යයි.',
  },
  {
    title: 'Abhyanga – Traditional Warm Herbal Oil Body Therapy',
    category: T,
    city: 'Colombo',
    level: 'Featured',
    images: ['massage-a', 'massage-b'],
    en: 'Abhyanga is a traditional Ayurvedic therapy using warm, herb-infused oils applied with long, rhythmic strokes by trained therapists. A relaxing 60-minute session in a calm, clean and private therapy room with fresh towels and herbal oils of your choice. Men and women are both welcome, and separate therapists are available.\nPrice: Rs. 7,500 per session. Please book in advance.',
    si: 'අභ්‍යංගය යනු පුහුණු චිකිත්සකයින් විසින් උණුසුම් ඖෂධීය තෙල් භාවිතයෙන් රිද්මානුකූලව සිදුකරන සම්ප්‍රදායික ආයුර්වේද සම්බාහන ප්‍රතිකාරයකි. නිහඬ, පිරිසිදු හා පෞද්ගලික ප්‍රතිකාර කාමරයක මිනිත්තු 60ක විවේකදායී සැසියක්; පිරිසිදු තුවා සහ ඔබ කැමති ඖෂධීය තෙල් සහිතයි. ස්ත්‍රී පුරුෂ දෙපාර්ශ්වයටම පිළිගනී, වෙන වෙනම චිකිත්සකයින් සිටී.\nමිල: සැසියකට රු. 7,500. කල්තියා වෙන්කර ගන්න.',
  },
  {
    title: 'Kizhi Herbal Poultice Therapy – Warm Herbal Pouch Treatment',
    category: T,
    city: 'Galle',
    level: 'Normal',
    images: ['kizhi-a'],
    en: 'Kizhi is a traditional Ayurvedic therapy in which warm pouches filled with herbs, rice or sand are gently applied over the body. Performed by trained therapists in a quiet therapy room, it is a soothing way to relax tired muscles after a long week. Session length is about 60 minutes.\nPrice: Rs. 8,500 per session. Advance booking required.',
    si: 'කිළි (Kizhi) යනු ඖෂධ පැළෑටි, සහල් හෝ වැලි පුරවන ලද උණුසුම් පොටලි ශරීරය මත සෙමින් තබා කරන සම්ප්‍රදායික ආයුර්වේද ප්‍රතිකාරයකි. පුහුණු චිකිත්සකයින් විසින් නිහඬ ප්‍රතිකාර කාමරයක සිදු කරන මෙය, සතියක වෙහෙසින් පසු මාංශපේශී ලිහිල් කර ගැනීමට සුවපහසු ක්‍රමයකි. ප්‍රතිකාර කාලය මිනිත්තු 60ක් පමණ.\nමිල: සැසියකට රු. 8,500. කල්තියා වෙන්කර ගැනීම අවශ්‍යයි.',
  },
  {
    title: 'Herbal Foot Bath & Padabhyanga – Relaxing Ayurvedic Foot Therapy',
    category: T,
    city: 'Matara',
    level: 'Normal',
    images: ['foot-c', 'foot-a', 'foot-d'],
    en: 'Soak your tired feet in a warm herbal foot bath, followed by a gentle Padabhyanga foot massage with herbal oil. A perfect way to unwind after a long day on your feet. Session length is about 45 minutes.\nPrice: Rs. 4,500 per session. Walk-ins welcome, appointments preferred.',
    si: 'වෙහෙසට පත් පාද උණුසුම් ඖෂධීය පාද නානයක ගිල්වා, පසුව ඖෂධීය තෙල් භාවිතයෙන් පාදාභ්‍යංග (පාද සම්බාහන) ප්‍රතිකාරයක් ලබා ගන්න. දිනපතා ඇවිදීමෙන් වෙහෙසට පත් දවසකට පසු විවේක ගැනීමට ඉතා සුදුසුයි. ප්‍රතිකාර කාලය මිනිත්තු 45ක් පමණ.\nමිල: සැසියකට රු. 4,500. කෙලින්ම පැමිණීමට ද හැක, වෙන්කර ගැනීම වඩා සුදුසුයි.',
  },
  {
    title: 'Ayurvedic Head, Face & Neck Therapy – Gentle Herbal Relaxation',
    category: T,
    city: 'Negombo',
    level: 'Normal',
    images: ['head-b', 'head-c', 'head-a'],
    en: 'A soothing head, face and neck therapy using warm herbal oils and gentle traditional techniques. A calm way to ease the tension of long working hours and screen time. Session length is about 40 minutes.\nPrice: Rs. 5,000 per session. Book ahead for evening slots.',
    si: 'උණුසුම් ඖෂධීය තෙල් සහ මෘදු සම්ප්‍රදායික ක්‍රම භාවිතයෙන් හිස, මුහුණ සහ බෙල්ල සඳහා සිදුකරන සුවපහසු ප්‍රතිකාරයකි. දිගුකාලීන වැඩ වේලාවන් සහ තිරය බැලීමෙන් ඇති වන ආතතිය අඩු කර ගැනීමට සන්සුන් ක්‍රමයකි. ප්‍රතිකාර කාලය මිනිත්තු 40ක් පමණ.\nමිල: සැසියකට රු. 5,000. සවස් වේලාවන් සඳහා කල්තියා වෙන්කර ගන්න.',
  },
  {
    title: 'Home-Visit Ayurvedic Therapy Service – Relax in Your Own Home',
    category: T,
    city: 'Gampaha',
    level: 'Normal',
    images: ['towel-a', 'foot-b'],
    en: 'Trained Ayurvedic therapists visit your home with all oils, towels and equipment. Choose from Abhyanga, foot therapy or head therapy. Female and male therapists are available on request. Service covers Gampaha and nearby areas.\nPrice: from Rs. 6,000 per visit. Please call a day before.',
    si: 'පුහුණු ආයුර්වේද චිකිත්සකයින් අවශ්‍ය සියලුම තෙල්, තුවා සහ උපකරණ සමඟ ඔබේ නිවසට පැමිණේ. අභ්‍යංගය, පාද ප්‍රතිකාර හෝ හිස් ප්‍රතිකාර අතරින් තෝරා ගන්න. ඉල්ලීම මත ස්ත්‍රී හෝ පුරුෂ චිකිත්සකයින් සිටී. ගම්පහ සහ අවට ප්‍රදේශවලට සේවය සපයයි.\nමිල: එක් පැමිණීමකට රු. 6,000 සිට. කරුණාකර දවසකට කලින් අමතන්න.',
  },
  {
    title: 'Ayurvedic Wellness Retreat – 7-Day Panchakarma Programme, Bentota',
    category: R,
    city: 'Bentota',
    level: 'Featured',
    images: ['retreat-1', 'retreat-2', 'retreat-3'],
    en: 'Relax and recharge at our peaceful Ayurvedic wellness retreat surrounded by tropical greenery. The 7-day programme includes a consultation, herbal therapies, healthy Sri Lankan meals, and yoga and meditation sessions. Comfortable rooms with meals included.\nPackage price: Rs. 145,000 per person. Contact us for dates and availability.',
    si: 'නිල්වන් ගස්වැල් මැද පිහිටි අපගේ නිසංසල ආයුර්වේද සුවතා නිවහනේ විවේකයක් ලබා නැවත ශක්තිමත් වන්න. දින 7ක වැඩසටහනට උපදේශනය, ඖෂධීය ප්‍රතිකාර, සෞඛ්‍ය සම්පන්න ශ්‍රී ලාංකික ආහාර, යෝග සහ භාවනා සැසි ඇතුළත්. ආහාර සමඟ පහසු කාමර සපයයි.\nපැකේජ් මිල: පුද්ගලයෙකුට රු. 145,000. දිනයන් සහ ඉඩකඩ ගැන දැන ගැනීමට අප අමතන්න.',
  },
  {
    title: 'Hill Country Ayurvedic Wellness Stay – 3 Nights, Nuwara Eliya',
    category: R,
    city: 'Nuwara Eliya',
    level: 'Normal',
    images: ['land-2', 'bench-a'],
    en: 'Enjoy a quiet 3-night wellness stay among the tea hills with cool mountain air. Includes daily herbal therapies, a consultation, healthy vegetarian meals and guided morning walks. Comfortable twin or double rooms.\nPackage price: Rs. 62,000 per person. Contact us for dates.',
    si: 'තේ වතු මැද සිසිල් කඳුකර සුළං සහිත නිසංසල රාත්‍රී 3ක සුවතා නවාතැනක් භුක්ති විඳින්න. දෛනික ඖෂධීය ප්‍රතිකාර, උපදේශනයක්, සෞඛ්‍ය සම්පන්න නිර්මාංශ ආහාර සහ මඟ පෙන්වන උදෑසන ඇවිදීම් ඇතුළත්. පහසු නිදන කාමර (twin හෝ double).\nපැකේජ් මිල: පුද්ගලයෙකුට රු. 62,000. දිනයන් සඳහා අප අමතන්න.',
  },
  {
    title: 'Weekend Beachside Relaxation Package – Ayurvedic Therapies, Hikkaduwa',
    category: R,
    city: 'Hikkaduwa',
    level: 'Normal',
    images: ['beach-a', 'beach-b'],
    en: 'Spend a relaxing weekend by the sea with two Ayurvedic therapy sessions, healthy Sri Lankan meals and a guided sunrise yoga session. Simple, clean rooms a short walk from the beach. 2 nights with breakfast and dinner included.\nPackage price: Rs. 38,000 per person (sharing).',
    si: 'මුහුද අසල විවේකී සති අන්තයක් ගත කරන්න — ආයුර්වේද ප්‍රතිකාර සැසි 2ක්, සෞඛ්‍ය සම්පන්න ශ්‍රී ලාංකික ආහාර සහ හිරු උදාවේ යෝග සැසියක් ඇතුළත්. වෙරළට ටිකක් දුරින් පිහිටි සරල, පිරිසිදු කාමර. රාත්‍රී 2ක්, උදෑසන සහ රාත්‍රී ආහාර ඇතුළත්.\nපැකේජ් මිල: පුද්ගලයෙකුට රු. 38,000 (බෙදාගෙන).',
  },
  {
    title: 'Traditional Ayurvedic Consultation & Herbal Treatment Centre',
    category: D,
    city: 'Colombo',
    level: 'Featured',
    images: ['ayurveda-clinic-1', 'ayurveda-clinic-2'],
    en: 'Traditional Ayurvedic consultations and herbal treatments based on authentic Sri Lankan Ayurvedic practice. Personal check-ups, herbal medicines prepared from natural ingredients, and diet and lifestyle guidance for everyday wellness.\nOpen Monday to Saturday, 8.30 am – 5.30 pm. Consultation fee: Rs. 1,500. Please contact us to book an appointment.',
    si: 'සම්භාව්‍ය ශ්‍රී ලාංකික ආයුර්වේද සම්ප්‍රදාය අනුව සිදුකරන ආයුර්වේද උපදේශනය සහ ඖෂධ පැළෑටි ප්‍රතිකාර. පුද්ගලික පරීක්ෂාව, ස්වාභාවික අමුද්‍රව්‍යවලින් සකසන ඖෂධ, සහ දෛනික සුවතාව සඳහා ආහාර පිළිවෙත් හා ජීවන රටා උපදෙස්.\nසඳුදා සිට සෙනසුරාදා දක්වා පෙ.ව. 8.30 – ප.ව. 5.30. උපදේශන ගාස්තුව: රු. 1,500. වේලාවක් වෙන්කර ගැනීමට අප අමතන්න.',
  },
  {
    title: 'Traditional Pulse Consultation (Nadi Pariksha) – Ayurvedic Practitioner',
    category: D,
    city: 'Anuradhapura',
    level: 'Normal',
    images: ['jars-b', 'stetho-a'],
    en: 'A traditional Ayurvedic pulse consultation to understand your body type (Prakruti) and daily habits, followed by personalised diet and lifestyle guidance. Calm, unhurried 30-minute appointments. Herbal formulations are prepared on the premises where recommended.\nConsultation fee: Rs. 2,000. Appointments Tuesday to Sunday.',
    si: 'ඔබගේ ශරීර ස්වභාවය (ප්‍රකෘතිය) සහ දෛනික පුරුදු අවබෝධ කර ගැනීමට සිදුකරන සම්ප්‍රදායික ආයුර්වේද නාඩි පරීක්ෂාව සහ පසුව ඔබට ගැලපෙන ආහාර හා ජීවන රටා උපදෙස්. හදිසියක් නැති, සන්සුන් මිනිත්තු 30ක වේලාවන්. නිර්දේශ කරන විට ඖෂධ සූත්‍ර ස්ථානයේම සකසා දෙයි.\nඋපදේශන ගාස්තුව: රු. 2,000. අඟහරුවාදා සිට ඉරිදා දක්වා වේලාවන් ලබා ගත හැක.',
  },
  {
    title: 'Online Ayurvedic Consultation – Video Call From Anywhere in Sri Lanka',
    category: D,
    city: 'Colombo',
    level: 'Normal',
    images: ['laptop-2'],
    en: 'Speak to an Ayurvedic doctor from the comfort of your home over a simple video call. Get personalised diet, daily routine and herbal wellness guidance, with a written summary sent to you on WhatsApp. 30-minute sessions, evenings and weekends available.\nFee: Rs. 2,500 per session.',
    si: 'සරල වීඩියෝ ඇමතුමක් ඔස්සේ නිවසේ සිටම ආයුර්වේද වෛද්‍යවරයෙකු සමඟ කතා කරන්න. ඔබට ගැලපෙන ආහාර, දෛනික චර්යාව සහ ඖෂධීය සුවතා උපදෙස් ලබා ගන්න; ලිඛිත සාරාංශයක් WhatsApp හරහා එවනු ලැබේ. මිනිත්තු 30ක සැසි, සවස් කාලයේ සහ සති අන්තයේ ද ඇත.\nගාස්තුව: සැසියකට රු. 2,500.',
  },
  {
    title: 'Ayurvedic Herbal Pharmacy – Herbal Medicines, Oils & Dried Herbs',
    category: H,
    city: 'Matale',
    level: 'Normal',
    images: ['jars-a', 'jars-c'],
    en: 'A wide range of traditional herbal medicines, medicated oils, dried herbs and herbal powders under one roof. Our staff can explain how each product is traditionally used. Open daily, 9 am – 7 pm. Island-wide courier delivery available.\nVisit us or order via WhatsApp.',
    si: 'සම්ප්‍රදායික ඖෂධීය බෙහෙත්, ඖෂධීය තෙල්, වියළි ඖෂධ පැළෑටි සහ ඖෂධීය කුඩු විශාල පරාසයක් එකම ස්ථානයකින්. එක් එක් නිෂ්පාදනය සම්ප්‍රදායිකව භාවිත කරන ආකාරය අපගේ කාර්ය මණ්ඩලය පැහැදිලි කරයි. දිනපතා පෙ.ව. 9 – ප.ව. 7. දිවයින පුරා කුරියර් බෙදාහැරීම ඇත.\nපැමිණෙන්න හෝ WhatsApp හරහා ඇණවුම් කරන්න.',
  },
  {
    title: 'Pure Herbal Hair & Body Oil – Traditional Sri Lankan Recipe',
    category: H,
    city: 'Galle',
    level: 'Normal',
    images: ['herbal-oil-1', 'herbal-oil-2'],
    en: 'Herbal oil blended from a traditional Sri Lankan recipe using coconut oil, natural herbs and leaves. Gentle for daily use on hair and skin, with no artificial colours. Bulk orders welcome and island-wide delivery available.\n200ml bottle: Rs. 1,250.',
    si: 'පොල්තෙල් සහ ස්වාභාවික පැළෑටි, කොළ භාවිතයෙන් සාම්ප්‍රදායික ශ්‍රී ලාංකික වට්ටෝරුවකට අනුව සකසන ඖෂධීය තෙල්. හිසකෙස් සහ සමට දෛනික භාවිතයට මෘදුයි, කෘත්‍රිම වර්ණක නැත. තොග ඇණවුම් පිළිගනී, දිවයින පුරා බෙදාහැරීම ඇත.\nමිලි ලීටර් 200 බෝතලය: රු. 1,250.',
  },
  {
    title: 'Cold-Pressed Virgin Coconut Oil – Pure, From Fresh Sri Lankan Coconuts',
    category: H,
    city: 'Kurunegala',
    level: 'Normal',
    images: ['coco-b', 'coco-a'],
    en: 'Pure cold-pressed virgin coconut oil made from fresh Sri Lankan coconuts, with no added chemicals or preservatives. Suitable for cooking, hair and skin care, and traditional oil pulling. Bulk and wholesale orders welcome.\n500ml bottle: Rs. 1,450.',
    si: 'නැවුම් ශ්‍රී ලාංකික පොල් වලින් සාදන ලද, රසායන ද්‍රව්‍ය හෝ කල් තබන ද්‍රව්‍ය එකතු නොකළ පිරිසිදු සීතල-පීඩන කන්‍යා පොල්තෙල්. උයන්නට, හිසකෙස් හා සම රැකවරණයට සහ සම්ප්‍රදායික තෙල් කටගාන්නට සුදුසුයි. තොග ඇණවුම් පිළිගනී.\nමිලි ලීටර් 500 බෝතලය: රු. 1,450.',
  },
  {
    title: 'Handmade Herbal Balm & Aloe Gel Set – Natural Everyday Skin Care',
    category: H,
    city: 'Kandy',
    level: 'Normal',
    images: ['balm-a', 'aloe-a'],
    en: 'Handmade herbal balm and fresh aloe gel, made in small batches from natural ingredients such as beeswax, coconut oil and herbs. Soft and gentle for everyday skin care, and a lovely gift.\nSet of 2: Rs. 2,200.',
    si: 'මීවැක්ස්, පොල්තෙල් සහ පැළෑටි වැනි ස්වාභාවික අමුද්‍රව්‍ය වලින් කුඩා කාණ්ඩ වශයෙන් අතින් සාදන ලද ඖෂධීය බාම් සහ නැවුම් කෝමාරිකා ජෙල්. දෛනික සම රැකවරණයට මෘදු හා සුවපහසුයි, තෑග්ගක් ලෙස ද ඉතා සුදුසුයි.\n2ක කට්ටලය: රු. 2,200.',
  },
  {
    title: 'Ceylon Herbal Tea Blends – Beli Mal, Ranawara & Lemongrass',
    category: P,
    city: 'Nuwara Eliya',
    level: 'Normal',
    images: ['tea-a', 'tea-c', 'tea-b'],
    en: 'Refreshing caffeine-free herbal tea blends made from traditional Sri Lankan herbs and flowers such as Beli Mal, Ranawara and lemongrass. Dried naturally and packed fresh. Gift boxes and wholesale available.\n100g pack: Rs. 650.',
    si: 'බෙලි මල්, රණවරා සහ සේර වැනි සම්ප්‍රදායික ශ්‍රී ලාංකික පැළෑටි හා මල් වලින් සාදන ලද කැෆේන් රහිත නැවුම් බෙහෙත් තේ මිශ්‍රණ. ස්වභාවිකව වියළා නැවුම්ව ඇසුරුම් කර ඇත. තෑගි පෙට්ටි සහ තොග මිලට ද ඇත.\nග්‍රෑම් 100 පැකට්ටුව: රු. 650.',
  },
  {
    title: 'Organic Spices & Dried Herb Powders – Turmeric, Cinnamon, Pepper & More',
    category: P,
    city: 'Matale',
    level: 'Normal',
    images: ['spices-a', 'spices-b'],
    en: 'Freshly ground Sri Lankan spices and dried herbs including turmeric, true cinnamon, black pepper and cardamom. Sun-dried with no colours or fillers added. Ideal for cooking and traditional home use. Wholesale orders welcome.\n250g packs from Rs. 480.',
    si: 'කහ, සැබෑ කුරුඳු, ගම්මිරිස් සහ කරදමුංගු ඇතුළු නැවුම්ව අඹරන ලද ශ්‍රී ලාංකික කුළුබඩු සහ වියළි ඖෂධ පැළෑටි. හිරු එළියේ වියළන ලද, වර්ණක හෝ වෙනත් මිශ්‍ර කිරීම් නැත. උයන්නට සහ සම්ප්‍රදායික ගෘහ භාවිතයට සුදුසුයි. තොග ඇණවුම් පිළිගනී.\nග්‍රෑම් 250 පැකට් රු. 480 සිට.',
  },
  {
    title: 'Morning Yoga & Meditation Classes – Beginners Welcome',
    category: Y,
    city: 'Colombo',
    level: 'Normal',
    images: ['yoga-a', 'yoga-b', 'bowl-a'],
    en: 'Start your day calmly with gentle yoga, breathing exercises and guided meditation. Small classes led by an experienced instructor, suitable for beginners and all ages. Mats provided. Monday, Wednesday and Friday, 6.00 – 7.15 am.\nFee: Rs. 6,000 per month. First class free.',
    si: 'මෘදු යෝග ව්‍යායාම, හුස්ම ව්‍යායාම සහ මඟ පෙන්වන භාවනාවෙන් ඔබේ දවස සන්සුන්ව ආරම්භ කරන්න. පළපුරුදු උපදේශකයෙකු යටතේ කුඩා පන්ති, ආධුනිකයන්ට සහ සියලු වයස් අයට සුදුසුයි. මැට් සපයනු ලැබේ. සඳුදා, බදාදා සහ සිකුරාදා පෙ.ව. 6.00 – 7.15.\nගාස්තුව: මසකට රු. 6,000. පළමු පන්තිය නොමිලේ.',
  },
  {
    title: 'Medicinal Herbal Plants & Saplings – Aloe Vera, Mint, Gotukola & More',
    category: P,
    city: 'Ratnapura',
    level: 'Normal',
    images: ['mint-a', 'aloe-b'],
    en: 'Healthy herbal plants and saplings for your home garden – aloe vera, mint, gotukola, curry leaf, tulsi and more. Grown in a family nursery without harmful chemicals. Bulk orders for gardens and wellness centres welcome.\nSaplings from Rs. 150.',
    si: 'ඔබේ නිවසේ සිටුවීම සඳහා කෝමාරිකා, මින්ට්, ගොටුකොළ, කරපිංචා, තුල්සි වැනි ඖෂධීය පැළෑටි හා පැළ. හානිකර රසායන ද්‍රව්‍ය නොමැතිව පවුලේ පැල නිවසක වගා කර ඇත. උද්‍යාන සහ සුවතා මධ්‍යස්ථාන සඳහා තොග ඇණවුම් පිළිගනී.\nපැළ රු. 150 සිට.',
  },
];

const removeDemoData = async () => {
  const seller = await User.findOne({ email: DEMO_EMAIL });
  if (!seller) return { ads: 0, images: 0 };

  const ads = await Ad.find({ user: seller._id }).select('images').lean();
  const adIds = ads.map((ad) => ad._id);

  await Order.deleteMany({ ad: { $in: adIds } });
  await Notification.deleteMany({ relatedAdId: { $in: adIds } });
  await Ad.deleteMany({ _id: { $in: adIds } });

  let images = 0;
  ads.flatMap((ad) => ad.images).forEach((imagePath) => {
    const filename = path.basename(imagePath);
    if (!filename.startsWith('demo-')) return;
    fs.rmSync(path.join(ADS_DIR, filename), { force: true });
    images += 1;
  });

  await User.deleteOne({ _id: seller._id });
  return { ads: adIds.length, images };
};

const seed = async () => {
  const mongoUri = process.env.MONGO_URI;
  if (!mongoUri) {
    console.error('[seed-demo] MONGO_URI is not set. Please configure it in your .env file.');
    process.exit(1);
  }

  await mongoose.connect(mongoUri);
  console.log('[seed-demo] Connected to MongoDB');

  if (process.argv.includes('--remove')) {
    const removed = await removeDemoData();
    console.log(`[seed-demo] Removed ${removed.ads} demo ads and ${removed.images} demo images.`);
    return;
  }

  const missing = DEMO_ADS.flatMap((ad) => ad.images)
    .map((name) => `demo-${name}.jpg`)
    .filter((file) => !fs.existsSync(path.join(ADS_DIR, file)));
  if (missing.length > 0) {
    console.error(`[seed-demo] Missing images in uploads/ads: ${missing.join(', ')}`);
    process.exit(1);
  }

  for (const name of CATEGORY_NAMES) {
    // eslint-disable-next-line no-await-in-loop
    await Category.findOneAndUpdate(
      { name },
      { name, slug: slugify(name) },
      { upsert: true, setDefaultsOnInsert: true }
    );
  }

  const categories = Object.fromEntries((await Category.find().lean()).map((c) => [c.name, c._id]));
  const levels = Object.fromEntries((await AdLevel.find().lean()).map((l) => [l.name, l._id]));
  for (const ad of DEMO_ADS) {
    if (!categories[ad.category]) throw new Error(`Category not found: ${ad.category}`);
    if (!levels[ad.level]) throw new Error(`Ad level not found: ${ad.level}`);
  }

  // Re-running replaces the previous demo ads but keeps the images on disk.
  const seller = await User.findOne({ email: DEMO_EMAIL });
  if (seller) {
    const oldAds = await Ad.find({ user: seller._id }).select('_id').lean();
    const oldIds = oldAds.map((ad) => ad._id);
    await Order.deleteMany({ ad: { $in: oldIds } });
    await Notification.deleteMany({ relatedAdId: { $in: oldIds } });
    await Ad.deleteMany({ _id: { $in: oldIds } });
  }

  // Random password nobody knows — the demo seller is never meant to log in.
  const password = await bcrypt.hash(crypto.randomBytes(24).toString('hex'), 10);
  const owner =
    seller ||
    (await User.create({
      name: 'Demo Seller',
      email: DEMO_EMAIL,
      password,
      whatsappNumber: DEMO_WHATSAPP,
    }));

  const HOUR = 60 * 60 * 1000;
  const now = Date.now();
  const docs = DEMO_ADS.map((ad, index) => ({
    title: ad.title,
    description: `${ad.en}\n\n${ad.si}`,
    city: ad.city,
    images: ad.images.map((name) => `/uploads/ads/demo-${name}.jpg`),
    whatsappNumber: DEMO_WHATSAPP,
    category: categories[ad.category],
    user: owner._id,
    status: 'approved',
    adLevel: levels[ad.level],
    // Spread over the last ~10 days so the listing doesn't look bulk-created.
    createdAt: new Date(now - (index * 12 + 2) * HOUR),
  }));

  const created = await Ad.insertMany(docs);
  console.log(`[seed-demo] Created ${created.length} approved demo ads owned by ${DEMO_EMAIL}`);
};

seed()
  .catch((error) => {
    console.error('[seed-demo] Failed:', error);
    process.exitCode = 1;
  })
  .finally(() => mongoose.disconnect());

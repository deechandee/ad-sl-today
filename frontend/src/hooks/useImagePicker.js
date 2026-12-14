import { useState } from 'react';
import { MAX_IMAGES } from '../config';
import { compressImage } from '../utils/compressImage';

const TOO_MANY_IMAGES_MESSAGE = 'උපරිම ඡායාරූප 3ක් උඩුගත කළ හැක. (Maximum 3 images allowed.)';
const NOT_AN_IMAGE_MESSAGE = 'ඡායාරූප පමණක් තෝරන්න. (Only image files are allowed.)';
const UNREADABLE_IMAGE_MESSAGE =
  'මෙම ඡායාරූපය කියවිය නොහැක. JPG හෝ PNG ඡායාරූපයක් තෝරන්න. (This photo could not be read.)';

/**
 * Newly picked ad photos as `{file, preview}` items. Every photo is
 * compressed in the browser before it is kept, so there is no size limit on
 * what the user may choose.
 *
 * @param {number} existingCount - photos already on the ad (edit form), which
 *   count toward the same MAX_IMAGES limit.
 */
export function useImagePicker(existingCount = 0) {
  const [images, setImages] = useState([]);
  const [imageError, setImageError] = useState('');
  const [processing, setProcessing] = useState(false);

  const addImages = async (fileList) => {
    // Copy before the first await — the input clears its FileList right after.
    const incoming = Array.from(fileList);
    let free = MAX_IMAGES - existingCount - images.length;
    setImageError('');
    setProcessing(true);
    for (const picked of incoming) {
      if (free <= 0) {
        setImageError(TOO_MANY_IMAGES_MESSAGE);
        break;
      }
      if (picked.type && !picked.type.startsWith('image/')) {
        setImageError(NOT_AN_IMAGE_MESSAGE);
        continue;
      }
      try {
        const file = await compressImage(picked);
        const item = { file, preview: URL.createObjectURL(file) };
        setImages((prev) => [...prev, item]);
        free -= 1;
      } catch {
        setImageError(UNREADABLE_IMAGE_MESSAGE);
      }
    }
    setProcessing(false);
  };

  const removeImage = (index) => {
    setImages((prev) => {
      const next = [...prev];
      const [removed] = next.splice(index, 1);
      if (removed) URL.revokeObjectURL(removed.preview);
      return next;
    });
  };

  return { images, imageError, processing, addImages, removeImage };
}

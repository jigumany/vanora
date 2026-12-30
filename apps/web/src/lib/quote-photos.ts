type PhotoSelection = Pick<File, 'name' | 'size' | 'lastModified'>;

export function mergePhotoSelection<T extends PhotoSelection>(existing: T[], incoming: T[], limit = 10): T[] | null {
  const merged = [...existing];

  for (const photo of incoming) {
    const alreadySelected = merged.some(current =>
      current.name === photo.name && current.size === photo.size && current.lastModified === photo.lastModified,
    );

    if (!alreadySelected) merged.push(photo);
  }

  return merged.length <= limit ? merged : null;
}

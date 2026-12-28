'use client';

import { useState } from 'react';

type Review = { name: string; text: string; source_label: string };

export function PublicReviewsCarousel({ reviews }: { reviews: Review[] }) {
  const slides = reviews;
  const [activeIndex, setActiveIndex] = useState(0);
  if (!reviews.length) return null;

  const activeReview = reviews[activeIndex];
  const move = (direction: -1 | 1) => setActiveIndex(index => (index + direction + slides.length) % slides.length);

  return <div className="mva-review-card">
    <span className="mva-google">Customer reviews</span>
    <div className="mva-review-slide" aria-live="polite" aria-atomic="true">
      <h3>{activeReview.name}</h3>
      <p>{activeReview.text}</p>
      <small className="mva-review-source">{activeReview.source_label}</small>
    </div>
    <div className="mva-review-controls">
      <button type="button" onClick={() => move(-1)} aria-label="Previous review"><span aria-hidden="true">←</span></button>
      <span aria-label={`Slide ${activeIndex + 1} of ${slides.length}`}>{activeIndex + 1} / {slides.length}</span>
      <button type="button" onClick={() => move(1)} aria-label="Next review"><span aria-hidden="true">→</span></button>
    </div>
  </div>;
}

import React from 'react';
import { render, screen } from '@testing-library/react';
import ReadingTime, {
  ReadingTimeProvider,
  useReadingTime,
} from '../../../src/components/ReadingTime';

function Consumer() {
  const readingTime = useReadingTime();

  return (
    <span data-testid="value">{readingTime ? readingTime.text : 'none'}</span>
  );
}

describe('ReadingTime Component', () => {
  test.each([
    [
      '5 min read',
      { text: '5 min read', minutes: 4.2, time: 252000, words: 840 },
    ],
    ['1 min read', { text: '1 min read', minutes: 0.01, time: 600, words: 2 }],
  ])('renders "%s"', (expected, readingTime) => {
    const { container } = render(<ReadingTime readingTime={readingTime} />);

    expect(screen.getByText(expected)).toBeInTheDocument();
    expect(container.firstChild).toHaveClass('readingTime');
  });

  test.each([
    ['undefined', undefined],
    ['null', null],
    ['0 words', { text: '0 min read', minutes: 0, time: 0, words: 0 }],
    ['missing words', { text: '3 min read', minutes: 3, time: 180000 }],
  ])('renders nothing for %s', (_label, readingTime) => {
    const { container } = render(<ReadingTime readingTime={readingTime} />);

    expect(container.firstChild).toBeNull();
  });
});

describe('ReadingTimeProvider', () => {
  test('passes the value to useReadingTime', () => {
    render(
      <ReadingTimeProvider value={{ text: '7 min read', words: 1400 }}>
        <Consumer />
      </ReadingTimeProvider>
    );

    expect(screen.getByTestId('value')).toHaveTextContent('7 min read');
  });

  test('returns undefined outside a provider', () => {
    render(<Consumer />);

    expect(screen.getByTestId('value')).toHaveTextContent('none');
  });

  test('renders its children', () => {
    render(
      <ReadingTimeProvider value={undefined}>
        <p>Child content</p>
      </ReadingTimeProvider>
    );

    expect(screen.getByText('Child content')).toBeInTheDocument();
  });
});

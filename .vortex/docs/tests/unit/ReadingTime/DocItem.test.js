import React from 'react';
import { render, screen } from '@testing-library/react';
import DocItemWrapper from '../../../src/theme/DocItem';
import ContentWrapper from '../../../src/theme/DocItem/Content';
import {
  ReadingTimeProvider,
  useReadingTime,
} from '../../../src/components/ReadingTime';

const mockUseDoc = jest.fn();

jest.mock(
  '@theme-original/DocItem',
  () => {
    const { useReadingTime: useValue } = jest.requireActual(
      '../../../src/components/ReadingTime'
    );

    return function MockDocItem(props) {
      const readingTime = useValue();

      return (
        <div data-testid="doc-item" data-doc-id={props.content.metadata.id}>
          {readingTime ? readingTime.text : 'none'}
        </div>
      );
    };
  },
  { virtual: true }
);

jest.mock(
  '@theme-original/DocItem/Content',
  () =>
    function MockContent({ children }) {
      return <div data-testid="doc-content">{children}</div>;
    },
  { virtual: true }
);

jest.mock(
  '@docusaurus/plugin-content-docs/client',
  () => ({ useDoc: () => mockUseDoc() }),
  { virtual: true }
);

function makeContent(readingTime) {
  const content = () => null;
  content.metadata = { id: 'installation' };
  content.readingTime = readingTime;

  return content;
}

describe('DocItem wrapper', () => {
  test('forwards props to the original DocItem', () => {
    render(<DocItemWrapper content={makeContent(undefined)} />);

    expect(screen.getByTestId('doc-item')).toHaveAttribute(
      'data-doc-id',
      'installation'
    );
  });

  test('provides the MDX readingTime export to descendants', () => {
    render(
      <DocItemWrapper
        content={makeContent({ text: '4 min read', words: 800 })}
      />
    );

    expect(screen.getByTestId('doc-item')).toHaveTextContent('4 min read');
  });

  test('provides undefined when the doc has no readingTime export', () => {
    render(<DocItemWrapper content={makeContent(undefined)} />);

    expect(screen.getByTestId('doc-item')).toHaveTextContent('none');
  });

  test('does not leak a value outside the wrapper', () => {
    function Outside() {
      return (
        <span data-testid="outside">{useReadingTime() ? 'set' : 'unset'}</span>
      );
    }

    render(
      <>
        <DocItemWrapper
          content={makeContent({ text: '4 min read', words: 800 })}
        />
        <Outside />
      </>
    );

    expect(screen.getByTestId('outside')).toHaveTextContent('unset');
  });
});

describe('DocItem/Content wrapper', () => {
  beforeEach(() => {
    mockUseDoc.mockReset();
  });

  function renderContent(readingTime) {
    return render(
      <ReadingTimeProvider value={readingTime}>
        <ContentWrapper>
          <p>Page body</p>
        </ContentWrapper>
      </ReadingTimeProvider>
    );
  }

  test('renders the reading time before the content', () => {
    mockUseDoc.mockReturnValue({ frontMatter: {} });

    const { container } = renderContent({ text: '6 min read', words: 1200 });

    expect(screen.getByText('6 min read')).toBeInTheDocument();
    expect(screen.getByText('Page body')).toBeInTheDocument();
    expect(container.firstChild).toHaveTextContent('6 min read');
    expect(container.lastChild).toHaveAttribute('data-testid', 'doc-content');
  });

  test.each([
    [
      'hide_reading_time is true',
      { hide_reading_time: true },
      { text: '6 min read', words: 1200 },
    ],
    ['the doc has no readingTime export', {}, undefined],
    ['the doc has 0 words', {}, { text: '0 min read', words: 0 }],
  ])('renders only the content when %s', (_label, frontMatter, readingTime) => {
    mockUseDoc.mockReturnValue({ frontMatter });

    const { container } = renderContent(readingTime);

    expect(screen.queryByText(/min read/)).not.toBeInTheDocument();
    expect(container.childNodes).toHaveLength(1);
    expect(screen.getByText('Page body')).toBeInTheDocument();
  });

  test('shows the reading time when hide_reading_time is false', () => {
    mockUseDoc.mockReturnValue({ frontMatter: { hide_reading_time: false } });

    renderContent({ text: '2 min read', words: 400 });

    expect(screen.getByText('2 min read')).toBeInTheDocument();
  });
});

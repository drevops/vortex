import React from 'react';
import DocItem from '@theme-original/DocItem';
import { ReadingTimeProvider } from '@site/src/components/ReadingTime';

// Docusaurus attaches the MDX named exports to 'props.content', but
// 'useDoc()' does not expose 'readingTime', so it is passed down here.
export default function DocItemWrapper(props) {
  return (
    <ReadingTimeProvider value={props.content.readingTime}>
      <DocItem {...props} />
    </ReadingTimeProvider>
  );
}

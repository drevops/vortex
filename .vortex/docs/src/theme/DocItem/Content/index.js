import React from 'react';
import Content from '@theme-original/DocItem/Content';
import { useDoc } from '@docusaurus/plugin-content-docs/client';
import ReadingTime, { useReadingTime } from '@site/src/components/ReadingTime';

export default function ContentWrapper(props) {
  const { frontMatter } = useDoc();
  const readingTime = useReadingTime();

  return (
    <>
      {!frontMatter.hide_reading_time && (
        <ReadingTime readingTime={readingTime} />
      )}
      <Content {...props} />
    </>
  );
}

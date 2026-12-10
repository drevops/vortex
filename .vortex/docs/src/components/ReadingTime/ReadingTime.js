import React, { createContext, useContext } from 'react';
import styles from './ReadingTime.module.css';

const ReadingTimeContext = createContext(undefined);

export function ReadingTimeProvider({ value, children }) {
  return (
    <ReadingTimeContext.Provider value={value}>
      {children}
    </ReadingTimeContext.Provider>
  );
}

export function useReadingTime() {
  return useContext(ReadingTimeContext);
}

// 'readingTime' is the 'reading-time' package result: 'text', 'minutes',
// 'time' and 'words'.
function ReadingTime({ readingTime }) {
  if (!readingTime || !readingTime.words) {
    return null;
  }

  return <div className={styles.readingTime}>{readingTime.text}</div>;
}

export default ReadingTime;

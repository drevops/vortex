import yml from 'eslint-plugin-yml';

const kebabCase = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

export default [
  ...yml.configs['flat/base'],
  {
    files: ['.github/workflows/*.yml'],
    rules: {
      // A job ID with a '-' appears in the path as 'jobs["job-id"]'.
      'yml/sort-keys': ['error', {
        pathPattern: '^jobs(\\.[\\w$]+|\\["[^"]+"\\])\\.steps\\[\\d+\\]$',
        order: ['name', 'id', 'if', 'uses', 'with', 'shell', 'working-directory', 'run', 'timeout-minutes', 'continue-on-error', 'env'],
      }],
      'no-restricted-syntax': ['error',
        {
          selector: `YAMLDocument > YAMLMapping > YAMLPair[key.value="jobs"] > YAMLMapping > YAMLPair > YAMLScalar.key[value!=${kebabCase}]`,
          message: 'Use kebab-case for a job ID.',
        },
        {
          selector: `YAMLPair[key.value="steps"] > YAMLSequence > YAMLMapping > YAMLPair[key.value="id"] > YAMLScalar.value[value!=${kebabCase}]`,
          message: 'Use kebab-case for a step ID.',
        },
      ],
    },
  },
  {
    files: ['.circleci/*.yml'],
    rules: {
      // Matches a 'run' step of a job, of a 'when' or 'unless' step, and of a
      // shared step in 'aliases'.
      'yml/sort-keys': ['error', {
        pathPattern: '^(aliases|jobs(\\.[\\w$]+|\\["[^"]+"\\])(\\.steps\\[\\d+\\]\\.(when|unless))?\\.steps)\\[\\d+\\]\\.run$',
        order: ['name', 'when', 'shell', 'working_directory', 'command', 'background', 'no_output_timeout', 'environment'],
      }],
      'no-restricted-syntax': ['error',
        {
          selector: `YAMLDocument > YAMLMapping > YAMLPair[key.value="jobs"] > YAMLMapping > YAMLPair > YAMLScalar.key[value!=${kebabCase}]`,
          message: 'Use kebab-case for a job name.',
        },
        {
          selector: `YAMLPair[key.value="parameters"] > YAMLMapping > YAMLPair > YAMLScalar.key[value!=${kebabCase}]`,
          message: 'Use kebab-case for a parameter name.',
        },
      ],
    },
  },
];

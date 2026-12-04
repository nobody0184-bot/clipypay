require("dotenv").config();
require("@nomicfoundation/hardhat-ethers");
require("@nomicfoundation/hardhat-chai-matchers");

const { subtask } = require("hardhat/config");
const {
  TASK_COMPILE_SOLIDITY_GET_SOLC_BUILD,
} = require("hardhat/builtin-tasks/task-names");
const solc = require("solc");

const deployerPrivateKey = process.env.BSC_TESTNET_DEPLOYER_PRIVATE_KEY;

subtask(TASK_COMPILE_SOLIDITY_GET_SOLC_BUILD).setAction(
  async ({ solcVersion }, _hre, runSuper) => {
    if (solcVersion === "0.8.26") {
      return {
        compilerPath: require.resolve("solc/soljson.js"),
        isSolcJs: true,
        version: solcVersion,
        longVersion: solc.version(),
      };
    }

    return runSuper();
  },
);

module.exports = {
  solidity: "0.8.26",
  networks: {
    hardhat: {
      chainId: 97,
    },
    bscTestnet: {
      url:
        process.env.BSC_TESTNET_RPC_URL ||
        "https://bsc-testnet-dataseed.bnbchain.org",
      chainId: 97,
      accounts: deployerPrivateKey ? [deployerPrivateKey] : [],
    },
  },
};
